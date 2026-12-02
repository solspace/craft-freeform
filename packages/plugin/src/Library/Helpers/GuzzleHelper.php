<?php

namespace Solspace\Freeform\Library\Helpers;

use CraftCms\Cms\Cms;
use CraftCms\Cms\Support\Arr;
use GuzzleHttp\Client;

use function GuzzleHttp\default_user_agent;

/**
 * Native Craft 6 Guzzle client factory (replaces Craft::createGuzzleClient()).
 */
final class GuzzleHelper
{
    /**
     * @param array<string, mixed> $config
     */
    public static function client(array $config = []): Client
    {
        $defaultConfig = [
            'headers' => [
                'User-Agent' => 'Craft/'.Cms::version().' '.default_user_agent(),
            ],
        ];

        $guzzleConfig = config('craft.guzzle', []);
        $generalConfig = Cms::config();

        $merged = Arr::merge($defaultConfig, \is_array($guzzleConfig) ? $guzzleConfig : [], $config);

        if ($generalConfig->httpProxy) {
            $merged['proxy'] = $generalConfig->httpProxy;
        }

        return new Client($merged);
    }

    /**
     * Applies property/setter configuration onto an object (replaces \Solspace\Freeform\Library\Helpers\GuzzleHelper::configure()).
     *
     * @param array<string, mixed> $properties
     */
    public static function configure(object $object, array $properties): object
    {
        foreach ($properties as $name => $value) {
            $object->{$name} = $value;
        }

        return $object;
    }
}
