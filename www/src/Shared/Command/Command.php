<?php

declare(strict_types=1);

namespace App\Shared\Command;

use Symfony\Component\Console\Command\Command as BaseCommand;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Contracts\Service\Attribute\Required;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Panelix CLI taban sınıfı.
 */
abstract class Command extends BaseCommand
{
    private ?TranslatorInterface $translator = null;

    #[Required]
    public function translate(TranslatorInterface $translator): void
    {
        $this->translator = $translator;
        $definition = $this->getNativeDefinition();
        $options = $definition->getOptions();
        foreach ($options as $name => $option) {
            if (!$option->getDescription() || $option->hasCompletion()) {
                continue;
            }

            $mode = match (true) {
                $option->isValueRequired() => InputOption::VALUE_REQUIRED,
                $option->isValueOptional() => InputOption::VALUE_OPTIONAL,
                $option->isNegatable() => InputOption::VALUE_NEGATABLE,
                default => InputOption::VALUE_NONE,
            };
            $options[$name] = new InputOption(
                $name,
                $option->getShortcut(),
                $mode | ($option->isArray() ? InputOption::VALUE_IS_ARRAY : 0),
                $this->message($option->getDescription()),
                $option->acceptValue() ? $option->getDefault() : null,
            );
        }
        $definition->setOptions($options);
    }

    public function getDescription(): string
    {
        return $this->message(parent::getDescription());
    }

    protected function message(string $text): string
    {
        return $this->translator?->trans($text) ?? $text;
    }

    protected function validateInput(InputInterface $input)
    {
        foreach ($this->getNativeDefinition()->getOptions() as $inputOption) {
            if (!$inputOption->isValueRequired()) {
                continue;
            }

            if (empty(trim((string)$input->getOption($inputOption->getName())))) {
                throw new \InvalidArgumentException(
                    sprintf($this->message('"%s" seçeneği bir değer gerektirir. %s'), $inputOption->getName(), $this->getDescription())
                );
            }
        }

        return null;
    }

    protected function writeErrorAndExit($output, \Exception $exception): int
    {
        $output->writeln(sprintf('<error>%s</error>', OutputFormatter::escape($this->message($exception->getMessage()))));

        return BaseCommand::FAILURE;
    }
}
