@php
    $mobileMenuItems = admin_menu_items();
    $mobileActiveMenu = $mobileMenuItems->first(fn ($item) => ! in_array($item->getKey(), ['settings', 'configuration'], true)
        && $item->haveChildren() && collect($item->getChildren())->contains(fn ($child) => $child->isActive()));
@endphp

<v-sidebar-drawer>
    <button type="button" class="rounded-md p-1.5 text-2xl hover:bg-gray-100 dark:hover:bg-gray-950 lg:hidden" aria-label="{{ __('admin::app.layouts.open-navigation') }}" data-mobile-sidebar-toggle>
        <span class="icon-menu" aria-hidden="true"></span>
    </button>
</v-sidebar-drawer>

@pushOnce('scripts')
    <script type="text/x-template" id="v-sidebar-drawer-template">
        <x-admin::drawer
            position="left"
            width="320px"
            class="lg:hidden [&>:nth-child(3)]:!m-0 [&>:nth-child(3)]:!rounded-l-none [&>:nth-child(3)]:!max-w-[320px] [&>:nth-child(3)]:max-sm:!w-[88vw]"
        >
            <x-slot:toggle>
                <button type="button" class="rounded-md p-1.5 text-2xl hover:bg-gray-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-brandColor dark:hover:bg-gray-950 lg:hidden" aria-label="{{ __('admin::app.layouts.open-navigation') }}" data-mobile-sidebar-toggle>
                    <span class="icon-menu" aria-hidden="true"></span>
                </button>
            </x-slot>

            <x-slot:header>
                @if ($logo = core()->getConfigData('general.general.admin_logo.logo_image'))
                    <img class="h-10 max-w-[180px] object-contain" src="{{ Storage::url($logo) }}" alt="{{ config('app.name') }}" />
                @else
                    <img class="h-10 max-w-[180px] object-contain dark:hidden" src="{{ vite()->asset('images/logo.svg') }}" alt="{{ config('app.name') }}" />
                    <img class="hidden h-10 max-w-[180px] object-contain dark:block" src="{{ vite()->asset('images/dark-logo.svg') }}" alt="{{ config('app.name') }}" />
                @endif
            </x-slot>

            <x-slot:content class="min-h-0 min-w-0 p-3">
                <nav class="grid w-full min-w-0 gap-2" aria-label="{{ __('admin::app.layouts.primary-navigation') }}" data-mobile-sidebar-nav>
                    @foreach ($mobileMenuItems as $menuItem)
                        @php
                            $menuKey = $menuItem->getKey();
                            $expandable = ! in_array($menuKey, ['settings', 'configuration'], true) && $menuItem->haveChildren();
                            $hasActiveChild = $expandable && collect($menuItem->getChildren())->contains(fn ($child) => $child->isActive());
                            $isMenuActive = $menuItem->isActive() || $hasActiveChild;
                            $menuLabel = core()->getConfigData('general.settings.menu.'.$menuKey) ?? $menuItem->getName();
                            $linkClass = 'menu-link flex w-full min-w-0 items-center gap-3 rounded-lg p-2 text-start focus-visible:outline focus-visible:outline-2 focus-visible:outline-brandColor '
                                . ($isMenuActive ? 'bg-brandColor text-white' : 'text-gray-700 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-950');
                        @endphp

                        <div class="menu-item min-w-0" data-menu-key="{{ $menuKey }}">
                            @if ($expandable)
                                <button
                                    type="button"
                                    class="{{ $linkClass }}"
                                    :aria-expanded="activeMenu === '{{ $menuKey }}'"
                                    aria-controls="crm-mobile-submenu-{{ $menuKey }}"
                                    @click="toggleMenu('{{ $menuKey }}')"
                                >
                            @else
                                <a href="{{ $menuItem->getUrl() }}" class="{{ $linkClass }}" @if ($menuItem->isActive()) aria-current="page" @endif>
                            @endif
                                <span class="{{ $menuItem->getIcon() }} shrink-0 text-2xl" aria-hidden="true"></span>
                                <span class="crm-sidebar-label min-w-0 flex-1 font-semibold">{{ $menuLabel }}</span>

                                @if ($expandable)
                                    <span class="shrink-0 text-lg" :class="activeMenu === '{{ $menuKey }}' ? 'icon-up-arrow' : 'icon-down-arrow'" aria-hidden="true"></span>
                                @endif

                            @if ($expandable)
                                </button>
                            @else
                                </a>
                            @endif

                            @if ($expandable)
                                <div
                                    id="crm-mobile-submenu-{{ $menuKey }}"
                                    class="ms-4 mt-1 grid gap-1 border-s border-gray-200 ps-2 dark:border-gray-700"
                                    v-show="activeMenu === '{{ $menuKey }}'"
                                >
                                    @foreach ($menuItem->getChildren() as $subMenuItem)
                                        @php
                                            $subMenuLabel = core()->getConfigData('general.settings.menu.'.$subMenuItem->getKey()) ?? $subMenuItem->getName();
                                        @endphp
                                        <a
                                            href="{{ $subMenuItem->getUrl() }}"
                                            class="crm-sidebar-label block rounded-lg p-2 text-sm {{ $subMenuItem->isActive() ? 'bg-brandColor text-white' : 'text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800' }}"
                                            @if ($subMenuItem->isActive()) aria-current="page" @endif
                                        >
                                            {{ $subMenuLabel }}
                                        </a>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endforeach
                </nav>
            </x-slot>
        </x-admin::drawer>
    </script>

    <script type="module">
        app.component('v-sidebar-drawer', {
            template: '#v-sidebar-drawer-template',

            data() {
                return { activeMenu: @js($mobileActiveMenu?->getKey()) };
            },

            methods: {
                toggleMenu(menuKey) {
                    this.activeMenu = this.activeMenu === menuKey ? null : menuKey;
                }
            },
        });
    </script>
@endPushOnce
