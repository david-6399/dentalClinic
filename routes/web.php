<?php

use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/home');

Route::livewire('/home', 'pages::guest.home')->name('guest.home');

Route::livewire('/doctors', 'pages::guest.doctor')->name('guest.doctor');

Route::livewire('/services', 'pages::guest.services')->name('guest.service');

Route::livewire('/contact', 'pages::guest.contact')->name('contact');

Route::livewire('/about', 'pages::guest.about')->name('guest.about');

Route::redirect('/admin', '/dashboard');

Route::middleware('auth')->group(function () {

    Route::livewire('/dashboard', 'pages::dashboard.main')->name('dashboard');
    Route::livewire('/dashboard/appointments', 'pages::dashboard.appointement')->name('dashboard.appointments');
    Route::livewire('/dashboard/patients', 'pages::dashboard.patient')->name('dashboard.patients');
    Route::livewire('/dashboard/doctors', 'pages::dashboard.doctors')->name('dashboard.doctors');
    Route::livewire('/dashboard/services', 'pages::dashboard.service')->name('dashboard.services');
    Route::livewire('/dashboard/customize-pages', 'pages::dashboard.costumize-pages')->name('dashboard.customize-pages');
    Route::livewire('/dashboard/profile', 'pages::dashboard.profile')->name('dashboard.profile');
    Route::livewire('/dashboard/notifications', 'pages::dashboard.notifications')->name('dashboard.notifications');

});

// ///////////////////////////////////////////////////////////

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
