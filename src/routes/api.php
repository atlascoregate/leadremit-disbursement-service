<?php

use Illuminate\Support\Facades\Route;

Route::group(['prefix' => 'v1'], function () {

    Route::group(['middleware' => ['validate-api-key', 'apiLog']], function () {
        Route::get('/banks', 'BanksController@banks');
        Route::post('/verify-account', 'BanksController@verify');
        Route::post('/disburse', 'DisbursementController@disburse');
        Route::get('/channel/balances', 'DisbursementController@getChannelBalances');
        Route::get('/requery/{reference}', 'DisbursementController@requery');
        Route::post('/queue-disburse', 'DisbursementController@disburseQueue');
        Route::post('/bulk-disburse', 'DisbursementController@disburseBulk');
        Route::post('/push-disburse', 'DisbursementController@disbursePush');
        Route::post('/re-query/disbursement-service', 'DisbursementController@requeryDisbursementService');
        Route::post('/verify-account-direct', 'BanksController@verifyDirect');
        Route::post('/processor/requery', 'DisbursementController@forceProcessorRequery');
        Route::post('/settlement/approve', 'SettlementController@approve');
        Route::post('/settlement/reject', 'SettlementController@reject');
        Route::get('/settlement-ref/{settlement_ref}/retry', 'SettlementController@retry');

        Route::get('/get-charges/{User:user}/{amount}/{bankCode}', 'DisbursementController@getTransactionCharge');
        Route::get('/check-limit/{user_id}/{amount}', 'DisbursementController@checkLimit');

        ##External API Routes
        Route::post('/accounts/validate', 'BanksController@verifyDirect');
        Route::post('/transact', 'DisbursementController@disburseQueue');

        Route::group(['prefix' => 'transactions'], function () {
            Route::get('/', 'TransactionController@all');
        });

        Route::group(['prefix' => 'wallet'], function () {
            Route::get('/', 'WalletController@all');
        });


        Route::post('/flagged', 'DisbursementController@handleFlagged');
    });

    Route::group(['middleware' => ['validate-channel-api-key', 'apiLog']], function () {

        Route::get('/channel/admin/balances', 'AdminChannelController@getAdminChannelBalances');
    });

    Route::group(['prefix' => 'notification'], function () {
        Route::post('/webhook-receiver', 'NotificationController@webhookReceiver');
    });
});
