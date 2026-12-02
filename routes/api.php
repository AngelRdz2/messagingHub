<?php

use App\Http\Controllers\Api\V1\ChannelController;
use App\Http\Controllers\Api\V1\ContactController;
use App\Http\Controllers\Api\V1\ConversationController;
use App\Http\Controllers\Api\V1\MessageController;
use App\Http\Controllers\ProviderWebhookController;
use Illuminate\Support\Facades\Route;

/*
| Webhooks de Meta/Twilio, uno por número (canal). Sin llave de API: se validan con la firma del proveedor.
|   https://<hub>/api/webhooks/whatsapp/{key del canal}
*/
Route::middleware('throttle:provider-webhooks')->prefix('webhooks/whatsapp')->group(function () {
    Route::get('{channel}', [ProviderWebhookController::class, 'verify'])->name('webhooks.whatsapp.verify');
    Route::post('{channel}', [ProviderWebhookController::class, 'receive'])->name('webhooks.whatsapp');
});

/*
| API para los sistemas (CRM, sistema automotriz…). Autenticación: "Authorization: Bearer hub_..." (llave de la empresa).
*/
Route::prefix('v1')->middleware(['hub.tenant', 'throttle:api'])->group(function () {
    Route::get('channels', [ChannelController::class, 'index']);

    Route::post('messages', [MessageController::class, 'store']);
    Route::post('messages/batch', [MessageController::class, 'batch']);
    Route::get('messages/{message}', [MessageController::class, 'show'])->whereNumber('message');

    Route::get('conversations', [ConversationController::class, 'index']);
    Route::prefix('conversations/{conversation}')->whereNumber('conversation')->group(function () {
        Route::get('/', [ConversationController::class, 'show']);
        Route::post('messages', [ConversationController::class, 'reply']);
        Route::post('notes', [ConversationController::class, 'note']);
        Route::post('take', [ConversationController::class, 'take']);
        Route::post('handoff', [ConversationController::class, 'handoff']);
        Route::post('return-to-bot', [ConversationController::class, 'returnToBot']);
        Route::post('close', [ConversationController::class, 'close']);
    });

    Route::get('contacts/{phone}', [ContactController::class, 'show']);
    Route::put('contacts/{phone}', [ContactController::class, 'update']);
});
