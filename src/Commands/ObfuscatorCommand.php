<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Commands;

use Illuminate\Console\Command;
use P5ych0\IdObfuscator\Exception\{InvalidCode, InvalidValue, UnknownProfile};
use P5ych0\LaravelIdObfuscator\Exception\EnvironmentSelectionFailure;
use P5ych0\LaravelIdObfuscator\Exception\UnsupportedModelKey;
use Symfony\Component\Console\Exception\InvalidArgumentException as ConsoleInvalidArgument;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Exception\RuntimeException as ConsoleRuntimeException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;
use ReflectionClass;

abstract class ObfuscatorCommand extends Command
{
    public function run(InputInterface $input, OutputInterface $output): int
    {
        try {
            return parent::run($input, $output);
        } catch (ConsoleInvalidArgument | InvalidOptionException | ConsoleRuntimeException $error) {
            // Symfony validates required arguments before Laravel invokes handle().
            return $this->renderFailure(
                new InvalidValue('Invalid command arguments.', 0, $error),
                2,
                $input->hasParameterOption('--json', true),
            );
        }
    }

    final public function handle(): int
    {
        try {
            $result = $this->executeAction();
            if ($this->option('json')) {
                $this->output->writeln(json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), OutputInterface::OUTPUT_RAW);
            } else {
                $this->line($this->textResult($result));
            }
            return 0;
        } catch (Throwable $error) {
            $status = $error instanceof InvalidCode || $error instanceof InvalidValue || $error instanceof UnknownProfile || $error instanceof UnsupportedModelKey ? 2 : 1;
            return $this->renderFailure($error, $status, (bool) $this->option('json'));
        }
    }
    abstract protected function executeAction(): array;
    protected function textResult(array $result): string
    {
        return json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }

    private function renderFailure(Throwable $error, int $status, bool $json): int
    {
        // Do not echo exception messages: callbacks and database errors may contain model data.
        $message = $status === 2 ? 'Invalid argument or public ID.' : 'Environment or configuration check failed.';
        if ($error instanceof EnvironmentSelectionFailure) {
            $message = EnvironmentSelectionFailure::DIAGNOSTIC;
        }
        if ($json) {
            $this->output->writeln(json_encode([
                'error' => $message,
                'type' => (new ReflectionClass($error))->getShortName(),
                'status' => $status,
            ], JSON_THROW_ON_ERROR), OutputInterface::OUTPUT_RAW);
        } else {
            $this->output->getErrorStyle()->writeln($message);
        }

        return $status;
    }
}
