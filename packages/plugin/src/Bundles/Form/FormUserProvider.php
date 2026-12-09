<?php

namespace Solspace\Freeform\Bundles\Form;

use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\User\Elements\User;

class FormUserProvider
{
    /** @var array<int, array<int, null|User>> */
    private array $usersBySite = [];

    /**
     * @param null|\Closure(int): (?User) $userResolver
     */
    public function __construct(
        private readonly ?\Closure $userResolver = null,
    ) {}

    public function getUser(?int $userId): ?User
    {
        if (!$userId) {
            return null;
        }

        $siteId = Sites::getCurrentSite()->id;
        if (!\array_key_exists($userId, $this->usersBySite[$siteId] ?? [])) {
            $this->usersBySite[$siteId][$userId] = $this->userResolver
                ? ($this->userResolver)($userId)
                : User::find()->id($userId)->one();
        }

        return $this->usersBySite[$siteId][$userId];
    }
}
