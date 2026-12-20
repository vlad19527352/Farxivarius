<?php
declare(strict_types=1);

/**
 * Минимальный S3-клиент на cURL с подписью AWS Signature V4.
 * Работает с path-style адресацией: <endpoint>/<bucket>/<key>
 * (Reg.ru Object Storage: https://s3.regru.cloud, region ru-1).
 *
 * Поддерживает: putFile, putString, deleteObject, presignedUrl (GET), headBucket.
 * Без внешних SDK.
 */
final class S3Client
{
    private string $endpoint;
    private string $region;
    private string $bucket;
    private string $accessKey;
    private string $secretKey;
    private string $prefix;
    private bool $pathStyle;
    private int $timeout;

    public function __construct(array $cfg)
    {
        $endpoint = rtrim((string)($cfg['endpoint'] ?? ''), '/');
        if ($endpoint === '') {
            throw new RuntimeException('S3: не задан endpoint');
        }
        if (empty($cfg['bucket'])) {
            throw new RuntimeException('S3: не задан bucket');
        }
        if (empty($cfg['key']) || empty($cfg['secret'])) {
            throw new RuntimeException('S3: не заданы ключи доступа (key/secret)');
        }

        $this->endpoint = $endpoint;
        $this->region = (string)($cfg['region'] ?? 'ru-1');
        $this->bucket = (string)$cfg['bucket'];
        $this->accessKey = (string)$cfg['key'];
        $this->secretKey = (string)$cfg['secret'];
        $this->prefix = trim((string)($cfg['prefix'] ?? ''), '/');
        $this->pathStyle = (bool)($cfg['path_style'] ?? true);
        $this->timeout = (int)($cfg['timeout'] ?? 60);
    }

    /** Полный ключ объекта с учётом prefix (например, original/2015/ab/...jpg). */
    public function objectKey(string $key): string
    {
        $key = ltrim($key, '/');
        if ($this->prefix === '') {
            return $key;
        }
        if ($key === $this->prefix || str_starts_with($key, $this->prefix . '/')) {
            return $key;
        }
        return $this->prefix . '/' . $key;
    }

    public function putFile(string $localPath, string $objectKey, string $contentType = 'application/octet-stream'): void
    {
        if (!is_file($localPath) || !is_readable($localPath)) {
            throw new RuntimeException('S3: файл недоступен для чтения: ' . $localPath);
        }
        $content = file_get_contents($localPath);
        if ($content === false) {
            throw new RuntimeException('S3: не удалось прочитать файл: ' . $localPath);
        }
        $this->putString($objectKey, $content, $contentType);
    }

    public function putString(string $objectKey, string $content, string $contentType = 'application/octet-stream'): void
    {
        $key = $this->objectKey($objectKey);
        $payloadHash = hash('sha256', $content);

        [$uri, $host] = $this->uriAndHost($key);
        $amzDate = gmdate('Ymd\THis\Z');

        $headers = [
            'host'                 => $host,
            'content-type'         => $contentType,
            'x-amz-content-sha256' => $payloadHash,
            'x-amz-date'           => $amzDate,
        ];

        $signedHeaders = $this->signedHeaders($headers);
        $signature = $this->signature('PUT', $uri, [], $headers, $payloadHash, $amzDate, $signedHeaders);

        $authorization = sprintf(
            'AWS4-HMAC-SHA256 Credential=%s/%s, SignedHeaders=%s, Signature=%s',
            $this->accessKey,
            $this->credentialScope($amzDate),
            $signedHeaders,
            $signature
        );

        $curlHeaders = [
            'Content-Type: ' . $contentType,
            'x-amz-content-sha256: ' . $payloadHash,
            'x-amz-date: ' . $amzDate,
            'Authorization: ' . $authorization,
            'Expect:',
        ];

        $ch = curl_init($this->endpoint . $uri);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => 'PUT',
            CURLOPT_POSTFIELDS     => $content,
            CURLOPT_HTTPHEADER     => $curlHeaders,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        $body = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($errno !== 0) {
            throw new RuntimeException('S3 PUT: ошибка сети (' . $errno . '): ' . $error);
        }
        if ($code < 200 || $code >= 300) {
            throw new RuntimeException('S3 PUT: HTTP ' . $code . ' ' . $this->shortBody($body));
        }
    }

    public function deleteObject(string $objectKey): void
    {
        $key = $this->objectKey($objectKey);
        $payloadHash = hash('sha256', '');
        [$uri, $host] = $this->uriAndHost($key);
        $amzDate = gmdate('Ymd\THis\Z');

        $headers = [
            'host'                 => $host,
            'x-amz-content-sha256' => $payloadHash,
            'x-amz-date'           => $amzDate,
        ];

        $signedHeaders = $this->signedHeaders($headers);
        $signature = $this->signature('DELETE', $uri, [], $headers, $payloadHash, $amzDate, $signedHeaders);

        $authorization = sprintf(
            'AWS4-HMAC-SHA256 Credential=%s/%s, SignedHeaders=%s, Signature=%s',
            $this->accessKey,
            $this->credentialScope($amzDate),
            $signedHeaders,
            $signature
        );

        $ch = curl_init($this->endpoint . $uri);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => 'DELETE',
            CURLOPT_HTTPHEADER     => [
                'x-amz-content-sha256: ' . $payloadHash,
                'x-amz-date: ' . $amzDate,
                'Authorization: ' . $authorization,
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        $body = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($errno !== 0) {
            throw new RuntimeException('S3 DELETE: ошибка сети (' . $errno . '): ' . $error);
        }
        // 204 — штатный ответ, 404 — объекта уже нет
        if (!in_array($code, [200, 204, 404], true)) {
            throw new RuntimeException('S3 DELETE: HTTP ' . $code . ' ' . $this->shortBody($body));
        }
    }

    /**
     * Временная подписанная ссылка на скачивание (GET).
     *
     * @param array<string,string> $extraQuery дополнительные query-параметры, например response-content-disposition
     */
    public function presignedUrl(string $objectKey, int $ttl = 600, array $extraQuery = []): string
    {
        $key = $this->objectKey($objectKey);
        $ttl = max(1, min($ttl, 604800));
        [$uri, $host] = $this->uriAndHost($key);

        $amzDate = gmdate('Ymd\THis\Z');
        $scope = $this->credentialScope($amzDate);

        $query = [
            'X-Amz-Algorithm'     => 'AWS4-HMAC-SHA256',
            'X-Amz-Credential'    => $this->accessKey . '/' . $scope,
            'X-Amz-Date'          => $amzDate,
            'X-Amz-Expires'       => (string)$ttl,
            'X-Amz-SignedHeaders' => 'host',
        ];

        foreach ($extraQuery as $k => $v) {
            $query[(string)$k] = (string)$v;
        }

        ksort($query, SORT_STRING);
        $canonicalQuery = $this->canonicalQuery($query);

        $headers = ['host' => $host];
        $signedHeaders = $this->signedHeaders($headers);
        $payloadHash = 'UNSIGNED-PAYLOAD';

        $canonicalRequest = "GET\n" . $uri . "\n" . $canonicalQuery . "\n"
            . $this->canonicalHeaders($headers) . "\n"
            . $signedHeaders . "\n" . $payloadHash;

        $stringToSign = "AWS4-HMAC-SHA256\n" . $amzDate . "\n" . $scope . "\n"
            . hash('sha256', $canonicalRequest);

        $signature = hash_hmac('sha256', $stringToSign, $this->signingKey($amzDate), true);
        $signatureHex = bin2hex($signature);

        return $this->endpoint . $uri . '?' . $canonicalQuery . '&X-Amz-Signature=' . $signatureHex;
    }

    /** Проверка доступа к бакету (HEAD). Возвращает HTTP-код или бросает исключение. */
    public function headBucket(): int
    {
        $uri = $this->pathStyle ? '/' . rawurlencode($this->bucket) : '/';
        $host = $this->hostFor();
        $payloadHash = hash('sha256', '');
        $amzDate = gmdate('Ymd\THis\Z');

        $headers = [
            'host'                 => $host,
            'x-amz-content-sha256' => $payloadHash,
            'x-amz-date'           => $amzDate,
        ];

        $signedHeaders = $this->signedHeaders($headers);
        $signature = $this->signature('HEAD', $uri, [], $headers, $payloadHash, $amzDate, $signedHeaders);

        $authorization = sprintf(
            'AWS4-HMAC-SHA256 Credential=%s/%s, SignedHeaders=%s, Signature=%s',
            $this->accessKey,
            $this->credentialScope($amzDate),
            $signedHeaders,
            $signature
        );

        $ch = curl_init($this->endpoint . $uri);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => 'HEAD',
            CURLOPT_NOBODY         => true,
            CURLOPT_HTTPHEADER     => [
                'x-amz-content-sha256: ' . $payloadHash,
                'x-amz-date: ' . $amzDate,
                'Authorization: ' . $authorization,
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($errno !== 0) {
            throw new RuntimeException('S3 HEAD: ошибка сети (' . $errno . '): ' . $error);
        }
        if ($code < 200 || $code >= 300) {
            throw new RuntimeException('S3 HEAD: HTTP ' . $code);
        }
        return $code;
    }

    // ---------- Внутреннее ----------

    private function hostFor(): string
    {
        $parts = parse_url($this->endpoint);
        $host = (string)($parts['host'] ?? '');
        if ($this->pathStyle) {
            return $host;
        }
        return $this->bucket . '.' . $host;
    }

    /** @return array{0:string,1:string} канонический URI и host */
    private function uriAndHost(string $key): array
    {
        $encodedKey = $this->encodeKey($key);
        if ($this->pathStyle) {
            return ['/' . rawurlencode($this->bucket) . '/' . $encodedKey, $this->hostFor()];
        }
        return ['/' . $encodedKey, $this->hostFor()];
    }

    private function encodeKey(string $key): string
    {
        $parts = explode('/', $key);
        return implode('/', array_map('rawurlencode', $parts));
    }

    /** @param array<string,string> $headers */
    private function canonicalHeaders(array $headers): string
    {
        $keys = array_keys($headers);
        sort($keys, SORT_STRING);
        $out = '';
        foreach ($keys as $k) {
            $out .= strtolower((string)$k) . ':' . trim((string)$headers[$k]) . "\n";
        }
        return $out;
    }

    /** @param array<string,string> $headers */
    private function signedHeaders(array $headers): string
    {
        $keys = array_map('strtolower', array_keys($headers));
        sort($keys, SORT_STRING);
        return implode(';', $keys);
    }

    /** @param array<string,string> $query */
    private function canonicalQuery(array $query): string
    {
        ksort($query, SORT_STRING);
        $parts = [];
        foreach ($query as $k => $v) {
            $parts[] = rawurlencode((string)$k) . '=' . rawurlencode((string)$v);
        }
        return implode('&', $parts);
    }

    private function credentialScope(string $amzDate): string
    {
        return substr($amzDate, 0, 8) . '/' . $this->region . '/s3/aws4_request';
    }

    private function signingKey(string $amzDate): string
    {
        $kDate = hash_hmac('sha256', substr($amzDate, 0, 8), 'AWS4' . $this->secretKey, true);
        $kRegion = hash_hmac('sha256', $this->region, $kDate, true);
        $kService = hash_hmac('sha256', 's3', $kRegion, true);
        return hash_hmac('sha256', 'aws4_request', $kService, true);
    }

    /**
     * @param array<string,string> $query
     * @param array<string,string> $headers
     */
    private function signature(
        string $method,
        string $uri,
        array $query,
        array $headers,
        string $payloadHash,
        string $amzDate,
        string $signedHeaders
    ): string {
        $canonicalRequest = $method . "\n" . $uri . "\n" . $this->canonicalQuery($query) . "\n"
            . $this->canonicalHeaders($headers) . "\n"
            . $signedHeaders . "\n" . $payloadHash;

        $scope = $this->credentialScope($amzDate);
        $stringToSign = "AWS4-HMAC-SHA256\n" . $amzDate . "\n" . $scope . "\n"
            . hash('sha256', $canonicalRequest);

        return bin2hex(hash_hmac('sha256', $stringToSign, $this->signingKey($amzDate), true));
    }

    private function shortBody($body): string
    {
        if (!is_string($body) || $body === '') {
            return '';
        }
        return mb_substr($body, 0, 300);
    }
}
