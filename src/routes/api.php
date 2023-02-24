<?php

use Illuminate\Support\Facades\Route;

Route::group(['prefix' => 'v1'], function () {
    Route::post('/verify-account-direct', 'BanksController@verifyDirect');
    Route::group(['middleware' => 'validate-api-key'], function () {

        Route::get('/banks', 'BanksController@banks');
        Route::post('/verify-account', 'BanksController@verify');
        Route::post('/disburse', 'DisbursementController@disburse');
        Route::get('/requery/{reference}', 'DisbursementController@requery');
        Route::post('/queue-disburse', 'DisbursementController@disburseQueue');
        Route::post('/bulk-disburse', 'DisbursementController@disburseBulk');
        Route::post('/push-disburse', 'DisbursementController@disbursePush');
        
        Route::group(['prefix' => 'transactions'], function () {
            Route::get('/', 'TransactionController@all');
        });

        Route::group(['prefix' => 'wallet'], function () {
            Route::get('/', 'WalletController@all');
        });
    });

    Route::group(['prefix' => 'notification'], function () {
        Route::post('/payout/{channel}', 'NotificationController@payout');
    });
});
