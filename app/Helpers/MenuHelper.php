<?php

namespace App\Helpers;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

class MenuHelper
{
    /**
     * Determine if a menu or submenu item should be visible to the given or authenticated user.
     *
     * @param object|array $item
     * @param User|null $user
     * @return bool
     */
    public static function isItemVisible(object|array $item, ?User $user = null): bool
    {
        $item = (object) $item;
        $user = $user ?? Auth::user();

        // If unauthenticated, hide menu items
        if (! $user) {
            return false;
        }

        // If specific user_type(s) are required for this item (e.g. developer only)
        if (isset($item->user_type) || isset($item->user_types)) {
            $requiredTypes = isset($item->user_types) ? (array) $item->user_types : [(string) $item->user_type];
            $userTypeValue = is_object($user->user_type) ? $user->user_type->value : (string) $user->user_type;

            if (! in_array($userTypeValue, $requiredTypes, true)) {
                return false;
            }
        }

        // Super Admin has unrestricted access to all general menu items
        if ($user->hasRole('super_admin')) {
            return true;
        }

        // If item has a submenu, it is visible if at least one of its children is visible
        if (isset($item->submenu) && is_array($item->submenu)) {
            foreach ($item->submenu as $subItem) {
                if (self::isItemVisible($subItem, $user)) {
                    return true;
                }
            }
            return false;
        }

        // If specific permission(s) are required for this item
        if (isset($item->permission)) {
            $permissions = is_array($item->permission) ? $item->permission : [$item->permission];

            foreach ($permissions as $permission) {
                if ($user->can($permission)) {
                    return true;
                }
            }

            return false;
        }

        // If no permission is defined (e.g. default Dashboard), it is visible to all authenticated users
        return true;
    }

    /**
     * Resolve the single highest-specificity active menu path for the current route.
     *
     * @param array $menu
     * @param string $currentRouteName
     * @return array<int>
     */
    public static function getActiveIndexPath(array $menu, string $currentRouteName): array
    {
        if ($currentRouteName === '') {
            return [];
        }

        $bestLeaf = ['score' => 0, 'path' => []];
        $bestParent = ['score' => 0, 'path' => []];

        self::findBestActivePath($menu, $currentRouteName, [], $bestLeaf, $bestParent);

        if ($bestLeaf['score'] > 0) {
            return $bestLeaf['path'];
        }

        return $bestParent['score'] > 0 ? $bestParent['path'] : [];
    }

    /**
     * Recursively find the best matching leaf and parent menu paths.
     */
    private static function findBestActivePath(
        array $items,
        string $currentRouteName,
        array $prefixPath,
        array &$bestLeaf,
        array &$bestParent
    ): void {
        foreach (array_values($items) as $index => $item) {
            $itemObj = (object) $item;

            if (isset($itemObj->menuHeader) || ! self::isItemVisible($itemObj)) {
                continue;
            }

            $currentPath = [...$prefixPath, $index];
            $hasSubmenu = isset($itemObj->submenu) && is_array($itemObj->submenu);
            $score = isset($itemObj->slug) ? self::scoreSlugMatch($currentRouteName, $itemObj->slug) : 0;

            if ($hasSubmenu) {
                if ($score > $bestParent['score']) {
                    $bestParent = ['score' => $score, 'path' => $currentPath];
                }

                self::findBestActivePath($itemObj->submenu, $currentRouteName, $currentPath, $bestLeaf, $bestParent);
            } elseif ($score > $bestLeaf['score']) {
                $bestLeaf = ['score' => $score, 'path' => $currentPath];
            }
        }
    }

    /**
     * Score how specifically a menu item's slug(s) match the current route name.
     */
    private static function scoreSlugMatch(string $currentRouteName, string|array $slugs): int
    {
        $bestScore = 0;

        foreach ((array) $slugs as $slug) {
            if (! is_string($slug) || $slug === '') {
                continue;
            }

            $score = 0;
            if ($currentRouteName === $slug) {
                $score = 10000 + strlen($slug);
            } else {
                $prefix = str_ends_with($slug, '.index') ? substr($slug, 0, -6) : $slug;
                if ($prefix !== '' && ($currentRouteName === $prefix || str_starts_with($currentRouteName, $prefix . '.'))) {
                    $score = 1000 + strlen($prefix);
                }
            }

            if ($score > $bestScore) {
                $bestScore = $score;
            }
        }

        return $bestScore;
    }
}
