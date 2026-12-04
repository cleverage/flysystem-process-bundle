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

namespace CleverAge\FlysystemProcessBundle\Tests\Task;

use CleverAge\FlysystemProcessBundle\Exception\UnexpectedValueException;
use CleverAge\FlysystemProcessBundle\Task\FileFetchTask;
use CleverAge\ProcessBundle\Configuration\ProcessConfiguration;
use CleverAge\ProcessBundle\Configuration\TaskConfiguration;
use CleverAge\ProcessBundle\Context\ContextualOptionResolver;
use CleverAge\ProcessBundle\Model\ProcessHistory;
use CleverAge\ProcessBundle\Model\ProcessState;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\UnableToWriteFile;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;

#[CoversClass(FileFetchTask::class)]
class FileFetchTaskTest extends TestCase
{
    private FilesystemOperator&MockObject $source;
    private FilesystemOperator&MockObject $destination;

    protected function setUp(): void
    {
        $this->source = $this->createMock(FilesystemOperator::class);
        $this->source->method('readStream')->willReturnCallback(static fn () => fopen('php://memory', 'r'));
        $this->source->method('fileExists')->willReturn(true);
        $this->destination = $this->createMock(FilesystemOperator::class);
    }

    public function testCopyWithRemoveSource(): void
    {
        $this->destination->expects($this->once())->method('writeStream')->with('file.txt');
        $this->source->expects($this->once())->method('delete')->with('file.txt');

        $state = $this->createState();

        $task = $this->createTask();
        $task->initialize($state);
        $task->execute($state);

        self::assertSame('file.txt', $state->getOutput());
    }

    public function testWriteFailureKeepsSourceAndFails(): void
    {
        $this->destination->expects($this->once())->method('writeStream')->willThrowException(UnableToWriteFile::atLocation('file.txt', 'Is a directory'));
        $this->source->expects($this->never())->method('delete');

        $state = $this->createState();

        $task = $this->createTask();
        $task->initialize($state);

        try {
            $task->execute($state);
            self::fail('The write failure should have been thrown');
        } catch (UnableToWriteFile) {
            self::assertNull($state->getOutput());
        }
    }

    public function testUnknownStorageFailsAtInitialization(): void
    {
        $this->destination->expects($this->never())->method('writeStream');
        $this->source->expects($this->never())->method('delete');
        $state = $this->createState('unknown');
        $task = $this->createTask();

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('Unknown storage "unknown" (option "destination_filesystem"), known storages: "source", "destination"');
        $task->initialize($state);
    }

    public function testTaskFailsExplicitlyWhenExecutedAfterAFailedInitialization(): void
    {
        $state = $this->createState('unknown');
        $task = $this->createTask();
        try {
            $task->initialize($state);
            self::fail('The initialization should have failed');
        } catch (UnexpectedValueException) {
        }

        $this->destination->expects($this->never())->method('writeStream');
        $this->source->expects($this->never())->method('delete');
        try {
            $task->execute($state);
            self::fail('The execution should have failed');
        } catch (UnexpectedValueException $exception) {
            self::assertSame('The storages of the task are not available: its initialization has failed, see the previous error', $exception->getMessage());
        }
        self::assertNull($state->getOutput());
    }

    private function createTask(): FileFetchTask
    {
        /** @var ServiceLocator<FilesystemOperator> $storages */
        $storages = new ServiceLocator([
            'source' => fn (): FilesystemOperator => $this->source,
            'destination' => fn (): FilesystemOperator => $this->destination,
        ]);

        return new FileFetchTask($storages);
    }

    private function createState(string $destination = 'destination'): ProcessState
    {
        $processConfiguration = new ProcessConfiguration('test', []);
        $state = new ProcessState($processConfiguration, new ProcessHistory($processConfiguration));
        $state->setContextualOptionResolver(new ContextualOptionResolver());
        $state->setContext([]);
        $state->setTaskConfiguration(new TaskConfiguration('task', FileFetchTask::class, [
            'source_filesystem' => 'source',
            'destination_filesystem' => $destination,
            'remove_source' => true,
        ]));
        $state->setInput('file.txt');

        return $state;
    }
}
