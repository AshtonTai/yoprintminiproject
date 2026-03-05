<?php

use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('uploads', function ($user) {
    return true;
});
