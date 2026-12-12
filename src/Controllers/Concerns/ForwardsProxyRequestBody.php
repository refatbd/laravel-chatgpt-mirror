<?php

declare(strict_types=1);

namespace Refatbd\LaravelChatGptMirror\Controllers\Concerns;

use GuzzleHttp\Psr7\MultipartStream;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\File\UploadedFile;

trait ForwardsProxyRequestBody
{
    private function proxyRequestBody(Request $request, array &$headers): string|MultipartStream
    {
        $body = $request->getContent();
        if ($body !== '' && str_contains(strtolower((string) $request->header('Content-Type')), 'application/json') && str_contains($body, '"_unigpt_headers"')) {
            $decoded = json_decode($body, false);
            if ($decoded instanceof \stdClass && isset($decoded->_unigpt_headers) && $decoded->_unigpt_headers instanceof \stdClass) {
                foreach (get_object_vars($decoded->_unigpt_headers) as $hk => $hv) {
                    if (is_string($hk) && is_string($hv) && preg_match('/\A(?:openai-sentinel-[a-z0-9-]+|x-openai-[a-z0-9-]+)\z/i', $hk) === 1) {
                        $headers[$hk] = $hv;
                    }
                }
                unset($decoded->_unigpt_headers);
                $reencoded = json_encode($decoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                if (is_string($reencoded)) {
                    $body = $reencoded;
                }
            }
        }
        if ($body !== '' || !str_starts_with(strtolower((string) $request->header('Content-Type')), 'multipart/form-data')) {
            return $body;
        }

        $fields = $request->request->all();
        $sdp = $fields['sdp'] ?? null;
        if (is_string($sdp) && str_starts_with($sdp, "v=0\r\n") && !str_ends_with($sdp, "\r\n")) {
            // Laravel's TrimStrings can remove the final line terminator from a WebRTC offer.
            $fields['sdp'] = $sdp . "\r\n";
        }

        // PHP may consume the raw multipart body before Laravel receives the request.
        $body = new MultipartStream([
            ...$this->multipartParts($fields),
            ...$this->multipartParts($request->allFiles()),
        ]);
        foreach (array_keys($headers) as $headerName) {
            if (strtolower($headerName) === 'content-type') {
                unset($headers[$headerName]);
            }
        }
        $headers['Content-Type'] = 'multipart/form-data; boundary=' . $body->getBoundary();

        return $body;
    }

    private function multipartParts(array $fields, ?string $parent = null): array
    {
        $parts = [];
        foreach ($fields as $key => $value) {
            $name = $parent === null ? (string) $key : "{$parent}[{$key}]";
            if (is_array($value)) {
                array_push($parts, ...$this->multipartParts($value, $name));
            } elseif ($value instanceof UploadedFile) {
                if ($value->isValid()) {
                    $parts[] = [
                        'name' => $name,
                        'contents' => Utils::tryFopen($value->getPathname(), 'rb'),
                        'filename' => $value->getClientOriginalName(),
                        'headers' => ['Content-Type' => $value->getClientMimeType()],
                    ];
                }
            } elseif ($value !== null) {
                $parts[] = ['name' => $name, 'contents' => (string) $value];
            }
        }

        return $parts;
    }
}
