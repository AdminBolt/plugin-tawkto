<?php

declare(strict_types=1);

use AdminBolt\Plugin\Plugin;
use AdminBolt\TawkTo\TawkToPlugin;

require __DIR__ . '/../vendor/autoload.php';

TawkToPlugin::register(Plugin::boot(__DIR__))->run();
