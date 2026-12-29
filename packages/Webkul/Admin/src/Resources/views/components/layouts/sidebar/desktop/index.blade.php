<aside
    ref="sidebar"
    class="crm-desktop-sidebar fixed z-[10002] flex flex-col border-gray-200 bg-white pt-2 dark:border-gray-800 dark:bg-gray-900 max-lg:hidden ltr:border-r rtl:border-l"
    data-desktop-sidebar
    @pointerenter="onSidebarEnter"
    @pointerleave="onSidebarLeave"
    @focusin="onSidebarFocusIn"
    @focusout="onSidebarFocusOut"
>
    <div class="crm-sidebar-scroll journal-scroll min-h-0 flex-1 overflow-y-auto overflow-x-hidden px-2 pb-3">
        <nav id="crm-desktop-navigation" class="grid w-full gap-1.5" aria-label="{{ __('admin::app.layouts.primary-navigation') }}">
            @foreach (admin_menu_items() as $menuItem)
                @php
                    $menuKey = $menuItem->getKey();
                    $expandable = ! in_array($menuKey, ['settings', 'configuration'], true) && $menuItem->haveChildren();
                    $hasActiveChild = $expandable && collect($menuItem->getChildren())->contains(fn ($child) => $child->isActive());
                    $isActive = $menuItem->isActive() || $hasActiveChild;
                    $menuLabel = core()->getConfigData('general.settings.menu.'.$menuKey) ?? $menuItem->getName();
                    $linkClass = 'crm-sidebar-link flex w-full min-w-0 items-center gap-2 rounded-lg px-2 py-2 text-start font-medium focus-visible:outline focus-visible:outline-2 focus-visible:outline-brandColor '
                        . ($isActive ? 'bg-brandColor text-white' : 'text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800');
                @endphp

                <div
                    class="min-w-0"
                    data-menu-key="{{ $menuKey }}"
                    @if ($hasActiveChild) data-active-submenu @endif
                >
                    @if ($expandable)
                        <button
                            type="button"
                            class="{{ $linkClass }}"
                            :class="{ 'justify-center': !sidebarExpanded }"
                            aria-label="{{ $menuLabel }}"
                            title="{{ $menuLabel }}"
                            :aria-expanded="sidebarExpanded && expandedSidebarMenu === '{{ $menuKey }}'"
                            aria-controls="crm-submenu-{{ $menuKey }}"
                            data-sidebar-submenu
                            @click="toggleSidebarMenu('{{ $menuKey }}')"
                        >
                    @else
                        <a
                            href="{{ $menuItem->getUrl() }}"
                            class="{{ $linkClass }}"
                            :class="{ 'justify-center': !sidebarExpanded }"
                            aria-label="{{ $menuLabel }}"
                            title="{{ $menuLabel }}"
                            @if ($menuItem->isActive()) aria-current="page" @endif
                        >
                    @endif

                        <span class="{{ $menuItem->getIcon() }} shrink-0 text-2xl" aria-hidden="true"></span>
                        <span v-show="sidebarExpanded" class="crm-sidebar-label min-w-0 flex-1 text-sm">{{ $menuLabel }}</span>

                        @if ($expandable)
                            <span
                                v-show="sidebarExpanded"
                                class="shrink-0 text-lg"
                                :class="expandedSidebarMenu === '{{ $menuKey }}' ? 'icon-up-arrow' : 'icon-down-arrow'"
                                aria-hidden="true"
                            ></span>
                        @endif

                    @if ($expandable)
                        </button>
                    @else
                        </a>
                    @endif

                    @if ($expandable)
                        <div
                            id="crm-submenu-{{ $menuKey }}"
                            class="ms-4 mt-1 grid gap-1 border-s border-gray-200 ps-2 dark:border-gray-700"
                            v-show="sidebarExpanded && expandedSidebarMenu === '{{ $menuKey }}'"
                        >
                            @foreach ($menuItem->getChildren() as $subMenuItem)
                                @php
                                    $subMenuLabel = core()->getConfigData('general.settings.menu.'.$subMenuItem->getKey()) ?? $subMenuItem->getName();
                                @endphp
                                <a
                                    href="{{ $subMenuItem->getUrl() }}"
                                    class="crm-sidebar-label block rounded-lg px-2 py-2 text-sm focus-visible:outline focus-visible:outline-2 focus-visible:outline-brandColor {{ $subMenuItem->isActive() ? 'bg-brandColor text-white' : 'text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800' }}"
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
    </div>
</aside>
