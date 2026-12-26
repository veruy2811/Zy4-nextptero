<?php

use Illuminate\\Support\\Facades\\Artisan;

Artisan::command('zy4:about', function (): void {
    $this->info('ZY4 NextPtero application bootstrap is installed.');
})->purpose('Display basic ZY4 NextPtero application information.');
