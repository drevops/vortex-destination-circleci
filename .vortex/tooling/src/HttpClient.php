<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * Sends HTTP requests.
 */
class HttpClient {

  /**
   * Seconds to wait for a response.
   */
  const TIMEOUT = 10;

  /**
   * Seconds to wait for a file.
   */
  const FETCH_TIMEOUT = 300;

  /**
   * Sends a request.
   *
   * A redirect is returned as the response, because curl repeats custom
   * headers, such as an API key, on the host it is redirected to.
   *
   * @param string $method
   *   The method, such as 'GET'.
   * @param string $url
   *   The URL.
   * @param list<string> $headers
   *   The headers, each as 'Name: value'.
   * @param string|null $body
   *   The body, or NULL to send none.
   *
   * @return \DrevOps\VortexTooling\HttpResponse
   *   The response, also when the request failed.
   */
  public function request(string $method, string $url, array $headers = [], ?string $body = NULL): HttpResponse {
    $options = [
      CURLOPT_CUSTOMREQUEST => strtoupper($method) ?: NULL,
      CURLOPT_FOLLOWLOCATION => FALSE,
      CURLOPT_HTTPHEADER => $headers,
      CURLOPT_TIMEOUT => self::TIMEOUT,
    ];

    if ($body !== NULL) {
      $options[CURLOPT_POSTFIELDS] = $body;
    }

    return $this->send($url, $options);
  }

  /**
   * Fetches a public file.
   *
   * Redirects are followed, but only to HTTPS. No headers can be given, so a
   * redirect cannot disclose any.
   *
   * @param string $url
   *   The URL.
   *
   * @return \DrevOps\VortexTooling\HttpResponse
   *   The response, also when the request failed.
   */
  public function fetch(string $url): HttpResponse {
    return $this->send($url, [
      CURLOPT_FOLLOWLOCATION => TRUE,
      CURLOPT_MAXREDIRS => 5,
      CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
      CURLOPT_TIMEOUT => self::FETCH_TIMEOUT,
    ]);
  }

  /**
   * Sends a request with curl.
   *
   * @param string $url
   *   The URL.
   * @param array<int, mixed> $options
   *   The curl options.
   *
   * @return \DrevOps\VortexTooling\HttpResponse
   *   The response, also when the request failed.
   */
  protected function send(string $url, array $options): HttpResponse {
    $handle = curl_init($url);

    // @codeCoverageIgnoreStart
    if ($handle === FALSE) {
      return new HttpResponse(0, error: 'The request could not be created');
    }
    // @codeCoverageIgnoreEnd

    curl_setopt_array($handle, $options + [CURLOPT_RETURNTRANSFER => TRUE]);

    $result = curl_exec($handle);
    $error = curl_errno($handle) !== 0 ? curl_error($handle) : '';
    $status = curl_getinfo($handle)['http_code'] ?? 0;

    return new HttpResponse($status, is_string($result) ? $result : '', $error);
  }

  /**
   * Sends a request with a JSON body.
   *
   * @param string $method
   *   The method, such as 'POST'.
   * @param string $url
   *   The URL.
   * @param list<string> $headers
   *   The headers, each as 'Name: value', without the content type.
   * @param array<string, mixed> $data
   *   The data to encode.
   *
   * @return \DrevOps\VortexTooling\HttpResponse
   *   The response, also when the request failed.
   */
  public function sendJson(string $method, string $url, array $headers, array $data): HttpResponse {
    return $this->request($method, $url, [...$headers, 'Content-Type: application/json'], self::encode($data));
  }

  /**
   * Encodes a value as JSON.
   *
   * @param mixed $value
   *   The value. Bytes that are not valid UTF-8 are replaced.
   *
   * @return string
   *   The JSON.
   */
  public static function encode(mixed $value): string {
    return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
  }

}
