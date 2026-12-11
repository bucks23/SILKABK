<?php

/*
|--------------------------------------------------------------------------
| Rekening tujuan transfer pembayaran layanan terapi
|--------------------------------------------------------------------------
| Ditampilkan di form upload bukti pembayaran orang tua.
| Atur lewat .env: PAYMENT_BANK_NAME, PAYMENT_ACCOUNT_NUMBER, PAYMENT_ACCOUNT_NAME
*/

return [
    'bank_name'      => env('PAYMENT_BANK_NAME', 'Bank BRI'),
    'account_number' => env('PAYMENT_ACCOUNT_NUMBER', '0000-0000-0000'),
    'account_name'   => env('PAYMENT_ACCOUNT_NAME', 'UPTD Layanan Anak Berkebutuhan Khusus'),
];
