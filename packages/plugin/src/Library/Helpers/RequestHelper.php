<?php

namespace Solspace\Freeform\Library\Helpers;

class RequestHelper
{
    public static function post(string $name, $defaultValue = null)
    {
        if (app()->runningInConsole()) {
            return $defaultValue;
        }

        return request()->post($name, $defaultValue);
    }
}
