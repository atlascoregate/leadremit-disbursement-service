<?php

namespace App\Interface;

interface AccountInterface
{
    public function __construct($data);
    public function lookup();
}
