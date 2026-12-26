<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * Reads an S3 bucket, without the AWS CLI.
 */
class S3Client {

  /**
   * Constructs the client.
   *
   * @param \DrevOps\VortexTooling\HttpClient $http
   *   The HTTP client.
   * @param string $bucket
   *   The bucket.
   * @param string $region
   *   The region of the bucket.
   * @param string $key
   *   The access key.
   * @param string $secret
   *   The secret key.
   */
  public function __construct(
    protected HttpClient $http,
    protected string $bucket,
    protected string $region,
    protected string $key,
    #[\SensitiveParameter]
    protected string $secret,
  ) {}

  /**
   * Lists the keys that start with a prefix.
   *
   * @param string $prefix
   *   The prefix. Keys with a slash after it are left out.
   *
   * @return list<string>
   *   The complete keys.
   */
  public function listKeys(string $prefix): array {
    $keys = [];
    $token = '';

    do {
      $query = ['delimiter' => '/', 'list-type' => '2', 'prefix' => $prefix] + ($token === '' ? [] : ['continuation-token' => $token]);
      ksort($query);
      $query = http_build_query($query, '', '&', PHP_QUERY_RFC3986);

      $response = $this->http->request('GET', sprintf('https://%s%s?%s', $this->getHost(), $this->getRoot(), $query), $this->sign($this->getHost(), $this->getRoot(), $query, new \DateTimeImmutable()));

      if (!$response->isOk()) {
        throw new \RuntimeException(sprintf('Unable to list the bucket %s: %s.', $this->bucket, $this->describeFailure($response)));
      }

      $list = @simplexml_load_string($response->body);

      if (!$list instanceof \SimpleXMLElement || $list->getName() !== 'ListBucketResult') {
        throw new \RuntimeException(sprintf('Unable to list the bucket %s: the response is not a list.', $this->bucket));
      }

      foreach ($list->Contents as $object) {
        $keys[] = (string) $object->Key;
      }

      $is_complete = (string) $list->IsTruncated !== 'true';
      $previous = $token;
      $token = (string) $list->NextContinuationToken;

      if (!$is_complete && ($token === '' || $token === $previous)) {
        throw new \RuntimeException(sprintf('Unable to list the bucket %s: the list is not complete.', $this->bucket));
      }
    } while (!$is_complete);

    return $keys;
  }

  /**
   * Downloads an object.
   *
   * @param string $key
   *   The key.
   * @param string $path
   *   Path to save it to.
   */
  public function download(string $key, string $path): void {
    $uri = $this->getRoot() . implode('/', array_map(rawurlencode(...), explode('/', $key)));
    $response = $this->http->download(sprintf('https://%s%s', $this->getHost(), $uri), $path, $this->sign($this->getHost(), $uri, '', new \DateTimeImmutable()));

    if (!$response->isOk()) {
      throw new \RuntimeException(sprintf('Unable to download %s from the bucket %s: %s.', $key, $this->bucket, $this->describeFailure($response)));
    }
  }

  /**
   * Signs a GET request with AWS Signature Version 4.
   *
   * @param string $host
   *   The host.
   * @param string $uri
   *   The encoded path, starting with a slash.
   * @param string $query
   *   The encoded query, sorted by name.
   * @param \DateTimeImmutable $time
   *   The time of the request.
   *
   * @return list<string>
   *   The headers to send, each as 'Name: value'.
   *
   * @see https://docs.aws.amazon.com/AmazonS3/latest/API/sig-v4-header-based-auth.html
   */
  public function sign(string $host, string $uri, string $query, \DateTimeImmutable $time): array {
    $time = $time->setTimezone(new \DateTimeZone('UTC'));
    $date = $time->format('Ymd');
    $timestamp = $time->format('Ymd\THis\Z');
    $payload_hash = hash('sha256', '');
    $signed_names = 'host;x-amz-content-sha256;x-amz-date';
    $scope = sprintf('%s/%s/s3/aws4_request', $date, $this->region);

    $request = implode("\n", [
      'GET',
      $uri,
      $query,
      'host:' . $host,
      'x-amz-content-sha256:' . $payload_hash,
      'x-amz-date:' . $timestamp,
      '',
      $signed_names,
      $payload_hash,
    ]);
    $text = implode("\n", ['AWS4-HMAC-SHA256', $timestamp, $scope, hash('sha256', $request)]);
    $signing_key = array_reduce([$date, $this->region, 's3', 'aws4_request'], static fn(string $key, string $part): string => hash_hmac('sha256', $part, $key, TRUE), 'AWS4' . $this->secret);

    return [
      'x-amz-content-sha256: ' . $payload_hash,
      'x-amz-date: ' . $timestamp,
      sprintf('Authorization: AWS4-HMAC-SHA256 Credential=%s/%s, SignedHeaders=%s, Signature=%s', $this->key, $scope, $signed_names, hash_hmac('sha256', $text, $signing_key)),
    ];
  }

  /**
   * Gets the host of the bucket.
   *
   * The certificate of S3 does not cover a bucket with a dot in a host name, so
   * the path has the name of such a bucket.
   *
   * @return string
   *   The host.
   */
  protected function getHost(): string {
    return sprintf('%ss3.%s.amazonaws.com', str_contains($this->bucket, '.') ? '' : $this->bucket . '.', $this->region);
  }

  /**
   * Gets the path that every key starts from.
   *
   * @return string
   *   The path, with a slash at the end.
   */
  protected function getRoot(): string {
    return str_contains($this->bucket, '.') ? '/' . rawurlencode($this->bucket) . '/' : '/';
  }

  /**
   * Describes a failed response.
   *
   * @param \DrevOps\VortexTooling\HttpResponse $response
   *   The response.
   *
   * @return string
   *   The status, and the error code of S3 if there is one.
   */
  protected function describeFailure(HttpResponse $response): string {
    return 'HTTP status ' . $response->describe() . (preg_match('/<Code>(\w+)<\/Code>/', $response->body, $matches) === 1 ? ' ' . $matches[1] : '');
  }

}
