<!DOCTYPE html>

<html
    class="{{ request()->cookie('dark_mode') === '1' ? 'dark' : '' }}"
    lang="{{ app()->getLocale() }}"
    dir="{{ in_array(app()->getLocale(), ['fa', 'ar']) ? 'rtl' : 'ltr' }}"
>

<head>

    {!! view_render_event('admin.layout.head.before') !!}

    <title>{{ $title ?? '' }}</title>

    <meta charset="UTF-8">

    <meta
        http-equiv="X-UA-Compatible"
        content="IE=edge"
    >
    <meta
        http-equiv="content-language"
        content="{{ app()->getLocale() }}"
    >

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1"
    >
    <meta
        name="base-url"
        content="{{ url()->to('/') }}"
    >
    <meta
        name="currency"
        content="{{
            json_encode([
                'code'   => config('app.currency'),
                'symbol' => core()->currencySymbol(config('app.currency'))])
            }}
        "
    >

    <meta name="crm-scheduling-timezone" content="{{ config('app.timezone') }}">
    @if(auth()->guard('user')->check() && app(\App\Services\CrmRealtime::class)->enabled())
        @php
            $localBrowser = in_array(request()->getHost(), ['localhost', '127.0.0.1'], true) && !request()->isSecure();
            $socketHost = config('crm-realtime.client_host') ?: ($localBrowser ? request()->getHost() : null);
            $socketScheme = config('crm-realtime.client_scheme') ?: ($localBrowser ? 'http' : 'https');
            $socketPort = (int) (config('crm-realtime.client_port') ?: ($localBrowser ? config('broadcasting.connections.reverb.options.port') : 443));
            if (request()->isSecure() && $socketScheme !== 'https') $socketHost = null;
        @endphp
        <meta name="crm-realtime" content="{{ json_encode([
            'enabled' => true,
            'userId' => (int) auth()->guard('user')->id(),
            'host' => $socketHost,
            'port' => $socketPort,
            'scheme' => $socketScheme,
            'key' => config('broadcasting.connections.reverb.key'),
            'authEndpoint' => route('crm.broadcast.auth', [], false),
            'csrfToken' => csrf_token(),
        ], JSON_THROW_ON_ERROR) }}">
    @endif


    @stack('meta')

    {{
        vite()->set(['src/Resources/assets/css/app.css', 'src/Resources/assets/js/app.js'])
    }}

    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@100..900&display=swap"
        rel="stylesheet"
    />

    <link
        rel="preload"
        as="image"
        href="{{ url('cache/logo/bagisto.png') }}"
    >

    @if ($favicon = core()->getConfigData('general.design.admin_logo.favicon'))
        <link
            type="image/x-icon"
            href="{{ Storage::url($favicon) }}"
            rel="shortcut icon"
            sizes="16x16"
        >
    @else
        <link
            type="image/x-icon"
            href="{{ vite()->asset('images/favicon.ico') }}"
            rel="shortcut icon"
            sizes="16x16"
        />
    @endif

    @php
        $brandColor = core()->getConfigData('general.settings.menu_color.brand_color') ?? '#0E90D9';
    @endphp

    @stack('styles')

    <style>
        :root {
            --brand-color: {{ $brandColor }};
        }

        {!! core()->getConfigData('general.content.custom_scripts.custom_css') !!}
    </style>

    {!! view_render_event('admin.layout.head.after') !!}
</head>

<body class="h-full font-inter dark:bg-gray-950">
    {!! view_render_event('admin.layout.body.before') !!}

    <div
        id="app"
        class="h-full"
    >
        <!-- Flash Message Blade Component -->
        <x-admin::flash-group />

        <!-- Confirm Modal Blade Component -->
        <x-admin::modal.confirm />

        {!! view_render_event('admin.layout.content.before') !!}

        @if (request()->boolean('embed'))
            <div class="min-h-screen bg-gray-100 p-4 dark:bg-gray-950">
                {{ $slot }}
            </div>
        @else
            <!-- Page Header Blade Component -->
            <x-admin::layouts.header />

            <div
                class="group/container crm-admin-layout flex gap-4"
                :class="sidebarExpanded ? 'sidebar-not-collapsed' : 'sidebar-collapsed'"
                v-cloak
                data-admin-sidebar="{{ app(\Webkul\Lead\Services\SourceAccessService::class)->isAdmin() ? 'true' : 'false' }}"
                ref="appLayout"
            >
                <!-- Page Sidebar Blade Component -->
                <x-admin::layouts.sidebar.desktop />

                <div class="admin-layout-main flex min-h-[calc(100vh-62px)] min-w-0 max-w-full flex-1 flex-col bg-gray-100 pt-3 dark:bg-gray-950">
                    <!-- Page Content Blade Component -->
                    <div class="admin-layout-content min-w-0 w-full px-4 pb-6">
                        {{ $slot }}
                    </div>

                    <!-- Powered By -->
                    <div class="admin-layout-footer mt-auto pt-6">
                        <div class="border-t bg-white py-5 text-center text-sm font-normal dark:border-gray-800 dark:bg-gray-900 dark:text-white max-md:py-3">
                            @php
                                $footerLabel = core()->getConfigData('general.settings.footer.label');

                                $footerLabel = str_replace([
                                    'Kr'.'ayin',
                                    'Web'.'kul',
                                    'http://www.'.'krayincrm'.'.com',
                                    'https://'.'krayincrm'.'.com',
                                    'https://'.'webkul'.'.com',
                                ], [
                                    'MaxoBiz',
                                    'MaxoBiz',
                                    'https://maxobiz.com',
                                    'https://maxobiz.com',
                                    'https://maxobiz.com',
                                ], $footerLabel);

                                $footerLabel = preg_replace(
                                    '/,\s*an open-source project'.' by\s*<span[^>]*>.*?<\/span>\./',
                                    '.',
                                    $footerLabel
                                );
                            @endphp

                            <p>{!! $footerLabel !!}</p>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        {!! view_render_event('admin.layout.content.after') !!}
    </div>

    {!! view_render_event('admin.layout.body.after') !!}

    @stack('scripts')

    {!! view_render_event('admin.layout.vue-app-mount.before') !!}

    <script>
        /**
         * Load event, the purpose of using the event is to mount the application
         * after all of our `Vue` components which is present in blade file have
         * been registered in the app. No matter what `app.mount()` should be
         * called in the last.
         */
        window.addEventListener("load", function(event) {
            app.mount("#app");
        });
    </script>

    {!! view_render_event('admin.layout.vue-app-mount.after') !!}
</body>

</html>
