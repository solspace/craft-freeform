<?php

namespace Solspace\Freeform\Library\Helpers;

class ResponseHelper
{
    private const POLICY_HEADER_KEY = 'Content-Security-Policy';

    private static array $rules = [];

    public function setContentSecurityPolicy($src, ...$policy): void
    {
        if (!isset(self::$rules[$src])) {
            self::$rules[$src] = [];
        }

        self::$rules[$src] = array_merge(self::$rules[$src], $policy);
        self::$rules[$src] = array_unique(self::$rules[$src]);
        self::$rules[$src] = array_filter(self::$rules[$src]);

        $compiledPolicy = [];
        foreach (self::$rules as $source => $policyUrls) {
            $compiledPolicy[] = $source.' '.implode(' ', $policyUrls);
        }

        $compiledPolicy = implode('; ', $compiledPolicy);

        // Replace any prior CSP for this request (PHP header() replace=true).
        header(self::POLICY_HEADER_KEY.': '.$compiledPolicy, true);
    }
}
