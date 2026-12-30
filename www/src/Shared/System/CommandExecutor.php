<?php

declare(strict_types=1);

namespace App\Shared\System;

use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

class CommandExecutor
{
    public function execute(Command $command, int|float $timeout = 30): void
    {
        $command->setOutput(null);
        $name = $command->name() ?? (new \ReflectionClass($command))->getShortName();
        $process = Process::fromShellCommandline($command->command(), sys_get_temp_dir());
        $process->setTimeout($timeout);
        if ($command instanceof Command\WriteFileCommand) {
            $process->setInput($command->content());
        } elseif ($command instanceof Command\FtpPasswordCommand) {
            $process->setInput($command->input());
        } elseif ($command instanceof Command\ChangeUserPasswordCommand) {
            $process->setInput($command->password());
        }

        // Process exceptions may contain arguments or input supplied by the caller.
        try {
            $process->run();
        } catch (ProcessTimedOutException) {
            throw new \RuntimeException(sprintf('Command "%s" timed out.', $name));
        } catch (\Exception) {
            throw new \RuntimeException(sprintf('Command "%s" could not run.', $name));
        }

        $output = trim($process->getOutput());
        if ($output === '') {
            $output = trim($process->getErrorOutput());
        }
        $command->setOutput($output === '' ? null : $output);
        if (!$process->isSuccessful()) {
            throw new \RuntimeException(sprintf('Command "%s" failed (exit %d).', $name, $process->getExitCode()));
        }
    }
}
