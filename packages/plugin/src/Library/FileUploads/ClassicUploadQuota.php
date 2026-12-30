<?php

namespace Solspace\Freeform\Library\FileUploads;

use yii\caching\CacheInterface;
use yii\mutex\Mutex;
use yii\web\HttpException;

class ClassicUploadQuota
{
    private const WINDOW_SECONDS = 600;

    public function __construct(private CacheInterface $cache, private Mutex $mutex) {}

    /** Returns zero if admitted, otherwise the number of seconds to wait before retrying. */
    public function reserve(string $requester, int $bytes, int $fileLimit, int $byteLimit): int
    {
        $key = 'freeform-classic-upload-quota-'.hash('sha256', $requester);
        if (!$this->mutex->acquire($key, 5)) {
            return 1;
        }

        try {
            $now = time();
            $quota = $this->cache->get($key);
            if (!\is_array($quota) || $quota['expires'] <= $now) {
                $quota = ['files' => 0, 'bytes' => 0, 'expires' => $now + self::WINDOW_SECONDS];
            }

            $retryAfter = $quota['expires'] - $now;
            if ($quota['files'] >= $fileLimit || $bytes > $byteLimit - $quota['bytes']) {
                return $retryAfter;
            }

            ++$quota['files'];
            $quota['bytes'] += $bytes;

            if (!$this->cache->set($key, $quota, $retryAfter)) {
                throw new HttpException(503);
            }

            return 0;
        } finally {
            $this->mutex->release($key);
        }
    }
}
