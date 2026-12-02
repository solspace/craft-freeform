<?php

namespace Solspace\Freeform\Library\Helpers;

use CraftCms\Cms\Site\Data\Site;
use CraftCms\Cms\Support\Facades\Sites;
use Solspace\Freeform\Freeform;

class SitesHelper
{
    public static function getPostedSite(): ?Site
    {
        if (app()->runningInConsole()) {
            return null;
        }

        $site = null;
        $query = request()->query('site');
        if ($query) {
            if (is_numeric($query)) {
                $site = Sites::getSiteById($query);
            } else {
                $site = Sites::getSiteByHandle($query);
            }
        }

        return $site;
    }

    public static function getCurrentCpSite(): ?Site
    {
        if (!self::isEnabled()) {
            return null;
        }

        $site = null;

        if (!app()->runningInConsole() && session()->isStarted()) {
            $query = request()->query('site');
            if ($query) {
                $site = Sites::getSiteByHandle($query);
            }
        }

        if (!$site) {
            $site = Sites::getCurrentSite();
        }

        return $site;
    }

    public static function getCurrentCpPageSiteId(): ?int
    {
        return self::getCurrentCpSite()?->id;
    }

    public static function getCurrentCpPageSiteHandle(): ?string
    {
        return self::getCurrentCpSite()?->handle;
    }

    public static function getFrontendSiteHandle(): ?string
    {
        if (!self::isEnabled()) {
            return null;
        }

        return Sites::getCurrentSite()->handle;
    }

    public static function getSiteHandlesForFrontend(): ?array
    {
        if (!self::isEnabled()) {
            return null;
        }

        return [self::getFrontendSiteHandle()];
    }

    public static function getEditableSites(): array
    {
        return Sites::getEditableSites()->all();
    }

    public static function getEditableSiteHandles(): ?array
    {
        return array_map(
            static fn ($site) => $site->handle,
            self::getEditableSites()
        );
    }

    public static function getEditableSiteIds(): ?array
    {
        return array_map(
            static fn ($site) => $site->id,
            self::getEditableSites()
        );
    }

    public static function isEnabled(): bool
    {
        if (!Freeform::getInstance()->edition()->isAtLeast(Freeform::EDITION_PRO)) {
            return false;
        }

        return Freeform::getInstance()->settings->isSitesEnabled();
    }
}
