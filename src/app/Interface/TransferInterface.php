<?php

namespace App\Interface;

interface TransferInterface
{
    public function __construct($data, $user);
    public function createAccount();
    public function depositInAccount();
}
