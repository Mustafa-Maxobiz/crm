<?php

namespace Webkul\Core;

use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Webkul\Core\Menu\MenuItem;

class Menu
{
    /**
     * Menu items.
     */
    private array $items = [];

    /**
     * Config menu.
     */
    private array $configMenu = [];

    /**
     * Contains current item key.
     */
    private string $currentKey = '';

    /**
     * Menu area for admin.
     */
    const ADMIN = 'admin';

    /**
     * Menu area for customer.
     */
    const CUSTOMER = 'customer';

    /**
     * Add a new menu item.
     */
    public function addItem(MenuItem $menuItem): void
    {
        $this->items[] = $menuItem;
    }

    /**
     * Get all menu items.
     */
    public function getItems(?string $area = null, string $key = ''): Collection
    {
        if (! $area) {
            throw new \Exception('Area must be provided to get menu items.');
        }

        $configMenu = collect(config("menu.$area"))->map(function ($item) {
            return Arr::except([
                ...$item,
                'url' => route($item['route'], $item['params'] ?? []),
            ], ['params']);
        });

        switch ($area) {
            case self::ADMIN:
                $this->configMenu = $configMenu
                    ->filter(fn ($item) => bouncer()->hasPermission($item['key']))
                    ->toArray();
                break;

            default:
                $this->configMenu = $configMenu->toArray();

                break;
        }

        // Active role permissions and route state may change while this menu
        // service remains in memory, so rebuild from the current request.
        $this->items = [];
        $this->currentKey = '';
        $this->prepareMenuItems();

        return collect($this->items)->sortBy(fn ($item) => $item->getPosition());
    }

    /**
     * Get admin menu by key or keys.
     */
    public function getAdminMenuByKey(array|string $keys): mixed
    {
        $items = $this->getItems('admin');

        $keysArray = (array) $keys;

        $filteredItems = $items->filter(fn ($item) => in_array($item->getKey(), $keysArray));

        return is_array($keys) ? $filteredItems : $filteredItems->first();
    }

    /**
     * Prepare menu items.
     */
    private function prepareMenuItems(): void
    {
        // Only authorized menu records carry usable route/name metadata.
        // Group children under the nearest authorized ancestor, or promote
        // an orphan to the root, rather than creating synthetic parents.
        $permitted = collect($this->configMenu)->keyBy('key');
        $children = [];
        foreach ($permitted as $key => $item) {
            $isCurrentRoute = ($item['exact'] ?? false)
                ? request()->routeIs($item['route'])
                : request()->fullUrlIs($item['url'].'*');
            if ($isCurrentRoute) {
                $this->currentKey = $key;
            }

            $parent = $key;
            do {
                $parent = str_contains($parent, '.') ? substr($parent, 0, strrpos($parent, '.')) : '';
            } while ($parent !== '' && ! $permitted->has($parent));
            $children[$parent][] = $item;
        }

        $build = function (string $parent) use (&$build, $children): Collection {
            return collect($children[$parent] ?? [])->sortBy('sort')->map(fn ($item) => new MenuItem(
                key: $item['key'],
                name: trans($item['name']),
                route: $item['route'],
                url: $item['url'],
                sort: $item['sort'],
                icon: $item['icon-class'],
                info: trans($item['info'] ?? ''),
                children: $build($item['key']),
                exact: $item['exact'] ?? false,
                activeRoutes: $item['active-routes'] ?? [],
            ))->values();
        };

        foreach ($build('') as $item) {
            $this->addItem($item);
        }
    }

    /**
     * Get current active menu.
     */
    public function getCurrentActiveMenu(?string $area = null): ?MenuItem
    {
        $currentKey = implode('.', array_slice(explode('.', $this->currentKey), 0, 2));

        return $this->findMatchingItem($this->getItems($area), $currentKey);
    }

    /**
     * Finding the matching item.
     */
    private function findMatchingItem($items, $currentKey): ?MenuItem
    {
        foreach ($items as $item) {
            if ($item->getKey() === $currentKey) {
                return $item;
            }

            if ($item->haveChildren()) {
                $matchingChild = $this->findMatchingItem($item->getChildren(), $currentKey);

                if ($matchingChild) {
                    return $matchingChild;
                }
            }
        }

        return null;
    }
}
