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

namespace CleverAge\FlysystemProcessBundle\Tests\DependencyInjection;

use CleverAge\FlysystemProcessBundle\CleverAgeFlysystemProcessBundle;
use CleverAge\FlysystemProcessBundle\Task\FileFetchTask;
use CleverAge\FlysystemProcessBundle\Task\ListContentTask;
use CleverAge\FlysystemProcessBundle\Task\RemoveFileTask;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface as PsrContainerInterface;
use Symfony\Component\Config\Definition\ArrayNode;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\Argument\ServiceLocatorArgument;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(CleverAgeFlysystemProcessBundle::class)]
class LoadExtensionTest extends TestCase
{
    public function testEveryServiceDefinitionFileIsLoaded(): void
    {
        $container = new ContainerBuilder();
        ExtensionLoader::load([], $container);

        $files = glob(\dirname(__DIR__, 2).'/config/services/*.php');
        self::assertIsArray($files);
        self::assertNotEmpty($files);
        foreach ($files as $file) {
            // The services of the file alone
            $fileContainer = new ContainerBuilder();
            (new PhpFileLoader($fileContainer, new FileLocator(\dirname($file))))->load(basename($file));
            $ids = [...array_keys($fileContainer->getDefinitions()), ...array_keys($fileContainer->getAliases())];
            $ids = array_diff($ids, ['service_container', ContainerInterface::class, PsrContainerInterface::class]);
            self::assertNotEmpty($ids, basename($file));
            foreach ($ids as $id) {
                self::assertTrue($container->has($id), \sprintf('Service "%s" of %s is not registered', $id, basename($file)));
            }
        }
    }

    /**
     * @return iterable<string, array{class-string, string}>
     */
    public static function provideTasks(): iterable
    {
        yield 'file_fetch' => [FileFetchTask::class, 'flysystem_file_fetch'];
        yield 'list_content' => [ListContentTask::class, 'flysystem_list_content'];
        yield 'remove_file' => [RemoveFileTask::class, 'flysystem_remove_file'];
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('provideTasks')]
    public function testTaskIsRegistered(string $class, string $code): void
    {
        $container = new ContainerBuilder();
        ExtensionLoader::load([], $container);

        // The class name is the service id
        $definition = $container->getDefinition($class);
        // Tasks are stateful: each process execution must get its own instance
        self::assertFalse($definition->isShared());
        // Referenced by its code in the process configurations (task: <code>)
        self::assertSame([['code' => $code]], $definition->getTag('cleverage.task'));
        // Private: fetched through the task registry only
        self::assertFalse($definition->isPublic());
        self::assertFalse($definition->hasTag('container.private'));

        // The Flysystem storages, indexed by name
        $storages = array_values(array_filter(
            $definition->getArguments(),
            static fn (mixed $argument): bool => $argument instanceof ServiceLocatorArgument
        ));
        self::assertCount(1, $storages);
        $taggedIterator = $storages[0]->getTaggedIteratorArgument();
        self::assertInstanceOf(TaggedIteratorArgument::class, $taggedIterator);
        self::assertSame('flysystem.storage', $taggedIterator->getTag());
        self::assertSame('storage', $taggedIterator->getIndexAttribute());
    }

    public function testEveryTaskIsTested(): void
    {
        $container = new ContainerBuilder();
        ExtensionLoader::load([], $container);

        $ids = array_filter(
            array_keys($container->getDefinitions()),
            static fn (string $id): bool => str_starts_with($id, 'CleverAge\\FlysystemProcessBundle\\Task\\')
        );
        self::assertEqualsCanonicalizing(array_column(iterator_to_array(self::provideTasks()), 0), array_values($ids));

        // Every task has its own code, prefixed by the bridge name
        $codes = array_column(iterator_to_array(self::provideTasks()), 1);
        self::assertSame($codes, array_unique($codes));
        foreach ($codes as $code) {
            self::assertStringStartsWith('flysystem_', $code);
        }

        // The former ids, removed in 4.0
        self::assertSame([], array_filter(
            array_keys($container->getAliases()),
            static fn (string $id): bool => str_starts_with($id, 'cleverage_flysystem_process.')
        ));
    }

    /**
     * @return iterable<string, array{class-string, bool}>
     */
    public static function provideTasksLogger(): iterable
    {
        yield 'file_fetch' => [FileFetchTask::class, false];
        yield 'list_content' => [ListContentTask::class, false];
        yield 'remove_file' => [RemoveFileTask::class, true];
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('provideTasksLogger')]
    public function testLoggerIsInjected(string $class, bool $logged): void
    {
        $container = new ContainerBuilder();
        ExtensionLoader::load([], $container);

        $definition = $container->getDefinition($class);
        $references = [];
        foreach ($definition->getArguments() as $argument) {
            if ($argument instanceof Reference) {
                $references[] = (string) $argument;
            }
        }
        self::assertNotContains('monolog.logger', $references);
        if ($logged) {
            // Logged in the process tasks channel: the "channel" of the "monolog.logger" tag only applies to a
            // reference to the "logger" service
            self::assertSame([['channel' => 'cleverage_process_task']], $definition->getTag('monolog.logger'));
            self::assertContains('logger', $references);
        } else {
            // No logger: the tag would have no effect
            self::assertFalse($definition->hasTag('monolog.logger'));
            self::assertNotContains('logger', $references);
        }
    }

    public function testConfigurationKeysAreRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Unrecognized option "foo" under "cleverage_flysystem_process"');

        ExtensionLoader::load([[], ['foo' => true]], new ContainerBuilder());
    }

    public function testEmptyConfigurationIsAccepted(): void
    {
        $container = new ContainerBuilder();
        ExtensionLoader::load([[], []], $container);

        self::assertTrue($container->hasDefinition(FileFetchTask::class));
    }

    public function testConfigurationHasNoOption(): void
    {
        $configuration = ExtensionLoader::getConfiguration();

        $tree = $configuration->getConfigTreeBuilder()->buildTree();
        self::assertInstanceOf(ArrayNode::class, $tree);
        // No option, with or without a default value
        self::assertSame([], $tree->getChildren());
        self::assertSame('cleverage_flysystem_process', $configuration->getConfigTreeBuilder()->buildTree()->getName());
    }
}
