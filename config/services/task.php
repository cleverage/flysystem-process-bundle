<?php

declare(strict_types=1);

/*
 * This file is part of the CleverAge/FlysystemProcessBundle package.
 *
 * Copyright (c) Clever-Age
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use CleverAge\FlysystemProcessBundle\Task\FileFetchTask;
use CleverAge\FlysystemProcessBundle\Task\ListContentTask;
use CleverAge\FlysystemProcessBundle\Task\RemoveFileTask;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set(FileFetchTask::class)
        ->share(false)
        ->args([tagged_locator('flysystem.storage', 'storage')])
        ->tag('cleverage.task', ['code' => 'flysystem_file_fetch']);

    $services->set(ListContentTask::class)
        ->share(false)
        ->args([tagged_locator('flysystem.storage', 'storage')])
        ->tag('cleverage.task', ['code' => 'flysystem_list_content']);

    $services->set(RemoveFileTask::class)
        ->share(false)
        ->args([
            service('logger'),
            tagged_locator('flysystem.storage', 'storage'),
        ])
        ->tag('monolog.logger', ['channel' => 'cleverage_process_task'])
        ->tag('cleverage.task', ['code' => 'flysystem_remove_file']);
};
