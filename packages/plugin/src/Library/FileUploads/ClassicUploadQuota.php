<?php

namespace Solspace\Freeform\Library\FileUploads;

use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

final class ClassicUploadQuota
{
    private const WINDOW_SECONDS = 600;

    public function reserve(string $requester, int $bytes, int $fileLimit, int $byteLimit): ?int
    {
        $key = 'freeform-classic-upload-quota-'.hash('sha256', $requester);

        return Cache::lock($key.'-lock', 15)->block(5, static function () use ($key, $bytes, $fileLimit, $byteLimit): ?int {
            $now = time();
            $quota = Cache::get($key);
            if (!\is_array($quota) || $quota['expires'] <= $now) {
                $quota = ['files' => 0, 'bytes' => 0, 'expires' => $now + self::WINDOW_SECONDS];
            }

            $retryAfter = $quota['expires'] - $now;
            if ($quota['files'] >= $fileLimit || $bytes > $byteLimit - $quota['bytes']) {
                return $retryAfter;
            }

            ++$quota['files'];
            $quota['bytes'] += $bytes;
            if (!Cache::put($key, $quota, $retryAfter)) {
                throw new ServiceUnavailableHttpException(null, 'File uploads are temporarily unavailable.');
            }

            return null;
        });
    }
}
