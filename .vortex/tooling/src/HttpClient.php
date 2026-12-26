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

    return Curl::run($url, $options);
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
    return Curl::run($url, [
      CURLOPT_FOLLOWLOCATION => TRUE,
      CURLOPT_MAXREDIRS => 5,
      CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
      CURLOPT_TIMEOUT => self::FETCH_TIMEOUT,
    ]);
  }

  /**
   * Downloads a file, for as long as data keeps arriving.
   *
   * A redirect is returned as the response, as in request().
   *
   * @param string $url
   *   The URL.
   * @param string $path
   *   Path to save the file to. It is also written when the download fails.
   * @param list<string> $headers
   *   The headers, each as 'Name: value'.
   *
   * @return \DrevOps\VortexTooling\HttpResponse
   *   The response. It has a body only when the download failed.
   */
  public function download(string $url, string $path, array $headers = []): HttpResponse {
    return Curl::run($url, [CURLOPT_FOLLOWLOCATION => FALSE, CURLOPT_HTTPHEADER => $headers] + Curl::LONG_TRANSFER, $path);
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
