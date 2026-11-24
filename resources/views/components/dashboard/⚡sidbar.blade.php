<?php

use Livewire\Component;

new class extends Component {
    //
};
?>

<div>
    <!-- Sidebar -->
    <div id="sidebar"
        class="fixed inset-y-0 left-0 z-40 w-64 bg-white dark:bg-gray-900 border-r border-gray-200 dark:border-gray-700 transform -translate-x-full transition-transform duration-300 ease-in-out md:translate-x-0 md:static md:inset-0 h-full">
        <div class="flex items-center justify-between p-4 border-b border-gray-200 dark:border-gray-700">
            <h1 class="text-xl font-bold text-gray-900 dark:text-white">Dental Clinic</h1>
            <button onclick="toggleSidebar()" class="md:hidden p-2 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-800">
                <i data-lucide="x" class="w-5 h-5 text-gray-500 dark:text-gray-400"></i>
            </button>
        </div>

        <nav class="p-4 space-y-2">
            <a href="{{ route('dashboard') }}"
                class="flex items-center space-x-3 px-4 py-3 rounded-lg 
                    @if(request()->routeIs('dashboard'))
                        bg-primary-100 dark:bg-primary-900 text-primary-700 dark:text-primary-300
                    @else
                        text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800 transition-colors duration-200
                    @endif
                ">
                <i data-lucide="layout-dashboard" class="w-5 h-5"></i>
                <span class="font-medium">Overview</span>
            </a>

            <a href="{{ route('dashboard.appointments') }}"
                class="flex items-center space-x-3 px-4 py-3 rounded-lg 
                    @if(request()->routeIs('*appointments*'))
                        bg-primary-100 dark:bg-primary-900 text-primary-700 dark:text-primary-300
                    @else
                        text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800 transition-colors duration-200
                    @endif
                ">
                <i data-lucide="calendar-days" class="w-5 h-5"></i>
                <span class="font-medium">Appointments</span>
            </a>

            <a href="{{ route('dashboard.patients') }}"
                class="flex items-center space-x-3 px-4 py-3 rounded-lg 
                    @if(request()->routeIs('dashboard.patients'))
                        bg-primary-100 dark:bg-primary-900 text-primary-700 dark:text-primary-300
                    @else
                        text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800 transition-colors duration-200
                    @endif
                ">
                <i data-lucide="users" class="w-5 h-5"></i>
                <span class="font-medium">Patients</span>
            </a>

            <a href="{{ route('dashboard.doctors') }}"
                class="flex items-center space-x-3 px-4 py-3 rounded-lg 
                    @if(request()->routeIs('dashboard.doctors'))
                        bg-primary-100 dark:bg-primary-900 text-primary-700 dark:text-primary-300
                    @else
                        text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800 transition-colors duration-200
                    @endif
                ">
                <i data-lucide="clipboard-list" class="w-5 h-5"></i>
                <span class="font-medium">Doctors</span>
            </a>

            <a href="{{ route('dashboard.services') }}"
                class="flex items-center space-x-3 px-4 py-3 rounded-lg 
                    @if(request()->routeIs('dashboard.services'))
                        bg-primary-100 dark:bg-primary-900 text-primary-700 dark:text-primary-300
                    @else
                        text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800 transition-colors duration-200
                    @endif
                ">
                <i data-lucide="briefcase-medical" class="w-5 h-5"></i>
                <span class="font-medium">Services</span>
            </a>
            <a href="{{ route('dashboard.customize-pages') }}"
                class="flex items-center space-x-3 px-4 py-3 rounded-lg 
                    @if(request()->routeIs('dashboard.customize-pages'))
                        bg-primary-100 dark:bg-primary-900 text-primary-700 dark:text-primary-300
                    @else
                        text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800 transition-colors duration-200
                    @endif
                ">
                <i data-lucide="panels-top-left" class="w-5 h-5"></i>
                <span class="font-medium">Customize pages</span>
            </a>
            <a href="{{ route('guest.home') }}"
                class="flex items-center space-x-3 px-4 py-3 rounded-lg text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800 transition-colors duration-200">
                <i data-lucide="undo-2" class="w-5 h-5"></i>
                <span class="font-medium">Back to web site</span>
            </a>
            
        </nav>

        <div class="absolute bottom-4 left-4 right-4 md:pb-20">
            <form action="{{route('logout')}}" method="POST">
                @csrf
                <button type="submit"
                    class="flex items-center space-x-3 px-4 py-3 rounded-lg text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-900/20 transition-colors duration-200">
                    <i data-lucide="receipt" class="w-5 h-5"></i>
                    <span class="font-medium">LogOut</span>
                </button>
            </form>
        </div>
    </div>

    <!-- Mobile overlay -->
    <div id="overlay" class="fixed inset-0 bg-black bg-opacity-50 z-30 hidden md:hidden" onclick="toggleSidebar()">
    </div>

</div>
