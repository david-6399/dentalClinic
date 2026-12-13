<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" lang="en" class="light">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name', 'Laravel') }}</title>

    <style>:root { --brand-primary: {{ $c['theme']['primary'] }}; --brand-accent: {{ $c['theme']['accent'] }}; }</style>

    <link rel="icon" type="image/svg+xml" href="{{ asset('images/favicon.svg') }}">

    <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.js"></script>


    <!-- Scripts -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="bg-gray-50 dark:bg-gray-900 flex h-dvh flex-col overflow-hidden font-sans antialiased text-gray-900 dark:text-gray-100">
    

    <livewire:dashboard.top-bar />
    
    <div class="flex min-h-0 flex-1">
        <livewire:dashboard.sidbar />
        <!-- Main Content -->
        <div class="flex min-h-0 min-w-0 flex-1 flex-col dark:bg-gray-950">
            {{ $slot }}
        </div>
    </div>

    <script>
        lucide.createIcons();

        document.addEventListener('livewire:init', () => {
            Livewire.hook('morph.updated', () => lucide.createIcons());
        });

        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            const overlay = document.getElementById('overlay');

            sidebar.classList.toggle('-translate-x-full');
            overlay.classList.toggle('hidden');
        }

        function toggleTheme() {
            const html = document.documentElement;
            html.classList.toggle('dark');

            // Save theme preference
            const isDark = html.classList.contains('dark');
            localStorage.setItem('theme', isDark ? 'dark' : 'light');
        }

        function openAddPopup() {
            document.getElementById('addPopup').classList.remove('hidden');
        }

        function closeAddPopup() {
            document.getElementById('addPopup').classList.add('hidden');
        }

        // Load saved theme
        const savedTheme = localStorage.getItem('theme');
        if (savedTheme === 'dark') {
            document.documentElement.classList.add('dark');
        }

    </script>
</body>

</html>
