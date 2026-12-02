<?php

use App\Livewire;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/*
| Panel de administración del hub: números de WhatsApp (proveedor y credenciales) y empresas (llaves de API).
| Los administradores se crean con: php artisan hub:admin correo@ejemplo.com
*/
Route::middleware('guest')->group(function () {
    Route::livewire('/login', Livewire\Auth\Login::class)->name('login');
});

Route::post('/logout', function (Request $request) {
    Auth::guard('web')->logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return redirect()->route('login');
})->middleware('auth')->name('logout');

Route::middleware('auth')->group(function () {
    Route::redirect('/', '/numeros');
    Route::livewire('/numeros', Livewire\Channels\Index::class)->name('channels.index');
    Route::livewire('/numeros/nuevo', Livewire\Channels\Form::class)->name('channels.create');
    Route::livewire('/numeros/{channel}', Livewire\Channels\Form::class)->name('channels.edit');
    Route::livewire('/empresas', Livewire\Tenants\Index::class)->name('tenants.index');
});
