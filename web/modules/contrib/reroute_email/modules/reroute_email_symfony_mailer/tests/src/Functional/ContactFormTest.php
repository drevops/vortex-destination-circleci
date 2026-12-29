<?php

declare(strict_types=1);

namespace Drupal\Tests\reroute_email_symfony_mailer\Functional;

use Drupal\contact\Entity\ContactForm;
use Drupal\mailer_override\OverrideManagerInterface;
use Drupal\mailer_policy\Entity\MailerPolicy;
use Drupal\reroute_email\RerouteEmailHandlerPluginInterface;
use Drupal\Tests\reroute_email\Functional\ContactFormTest as MainContactTest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Mime\Email;

/**
 * Test ability to reroute mail sent from the Contact module form.
 *
 * Overrides the base test because mailer_override's ContactOverride removes
 * the "recipients" field from the contact form admin UI. Recipients and email
 * configuration must be set via mailer_policy entities instead.
 *
 * @group reroute_email_symfony_mailer
 */
#[Group('reroute_email_symfony_mailer')]
#[IgnoreDeprecations]
#[RunTestsInSeparateProcesses]
class ContactFormTest extends MainContactTest {

  use SymfonyMailerTestTrait;

  /**
   * Reroute plugin id.
   */
  protected string $reroutePluginId = 'reroute_email_symfony_mailer';

  /**
   * {@inheritdoc}
   *
   * ContactMailer::sendMailMessages() sends multiple emails (notification,
   * autoreply). The notification is sent first, so we need the first captured
   * email rather than the last.
   */
  public function getRecentEmail(): RerouteEmailHandlerPluginInterface {
    $emails = \Drupal::keyValue('symfony_mailer_test')->get('emails', []);
    $email = reset($emails);
    $this->assertNotFalse($email, 'A captured email was found in the keyValue store.');
    $this->assertInstanceOf(Email::class, $email);

    return $this->createSymfonyEmailHandler($email);
  }

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'reroute_email_symfony_mailer',
    'mailer_override',

    // Override transport with CaptureTransport for testing.
    'symfony_mailer_test',
  ];

  /**
   * {@inheritdoc}
   */
  public function setUp(): void {
    parent::setUp();

    $storage = \Drupal::entityTypeManager()->getStorage('mailer_policy');
    /** @var \Drupal\mailer_policy\Entity\MailerPolicyInterface $global_policy */
    $global_policy = $storage->load('_') ?? $storage->create(['id' => '_']);
    $global_config = $global_policy->getConfiguration();
    $global_config['reroute_email'] = ['use_global' => TRUE];
    $global_policy->setConfiguration($global_config)->save();

    // Enable the contact override so emails go through ContactMailer and the
    // symfony_mailer pipeline, instead of the legacy MailManager path.
    \Drupal::configFactory()
      ->getEditable('mailer_override.settings')
      ->set('override.contact', OverrideManagerInterface::STATE_ENABLED)
      ->save();

    // Create the mailer policy for this contact form with the required
    // adjusters (email_to, email_subject, email_body). Without these,
    // EmailAdjusterManager::init() throws SkipMailException for missing
    // required_config.
    $this->setContactMailerPolicy(static::$originalDestination);
  }

  /**
   * Creates or updates the mailer policy for the contact form notification.
   *
   * @param string $recipient
   *   The recipient email address.
   */
  protected function setContactMailerPolicy(string $recipient): void {
    $policy_id = 'contact.page.mail..' . $this->contactFormId;
    $policy = MailerPolicy::loadOrCreate($policy_id);
    $config = $policy->getConfiguration();
    $config['email_to'] = [
      'addresses' => [
        ['value' => $recipient, 'display' => ''],
      ],
    ];
    $config['email_subject'] = ['value' => '[{{ form }}] {{ subject }}'];
    $config['email_body'] = [
      'content' => [
        'value' => '<p><a href="{{ sender_url }}">{{ sender_name }}</a> sent a message using the contact form at {{ form_url }}.</p>' . "\n" . '{{ contact_message }}',
        'format' => 'plain_text',
      ],
    ];
    $policy->setConfiguration($config);
    $policy->save();
  }

  /**
   * {@inheritdoc}
   *
   * @dataProvider basicNotificationDataProvider
   */
  #[DataProvider('basicNotificationDataProvider')]
  public function testBasicNotification(
    array $reroute_configure,
    string $notification_recipient,
    bool $reroute_expected = TRUE,
  ): void {
    // Configures reroute module settings.
    $this->configureRerouteEmail($reroute_configure);

    // Ensure state is clean before we start.
    \Drupal::keyValue('symfony_mailer_test')->delete('emails');

    // Set recipients via both the entity and the mailer policy.
    $contact_form = ContactForm::load($this->contactFormId);
    $contact_form->set('recipients', [$notification_recipient]);
    $contact_form->save();
    $this->setContactMailerPolicy($notification_recipient);

    $storage = \Drupal::entityTypeManager()->getStorage('mailer_policy');
    /** @var \Drupal\mailer_policy\Entity\MailerPolicyInterface $global_policy */
    $global_policy = $storage->load('_') ?? $storage->create(['id' => '_']);
    $global_config = $global_policy->getConfiguration();
    $global_config['reroute_email'] = ['use_global' => TRUE];
    $global_policy->setConfiguration($global_config)->save();

    // Rebuild caches to ensure the policy changes are picked up.
    $this->rebuildAll();

    // Prepares an array of the expected email.
    $email_details = [
      'to' => $notification_recipient,
      'subject' => $this->getRandomGenerator()->sentences(6, TRUE),
      'body' => $this->getRandomGenerator()->sentences(6, TRUE),
    ];

    // Goes to the contact page and sends an email.
    $this->drupalGet('contact');
    $this->submitForm([
      'subject[0][value]' => $email_details['subject'],
      'message[0][value]' => $email_details['body'],
    ], 'Send message');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains($this->confirmationMessage);

    // Verifies the email.
    $email_details['subject'] = "[{$this->contactFormId}] {$email_details['subject']}";
    $this->assertMailRerouted($email_details, $reroute_expected);
  }

}
