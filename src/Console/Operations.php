<?php

declare(strict_types=1);

namespace Dgtlss\Atlas\Console;

use Dgtlss\Atlas\Discovery\Builder;
use Dgtlss\Atlas\Preview\Reader;
use Dgtlss\Atlas\Preview\Routes;
use Dgtlss\Atlas\Preview\Tokens;
use Illuminate\Console\Command;
use InvalidArgumentException;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

final class Operations extends Command
{
    public function __construct(private string $operation)
    {
        [$this->description,$options] = match ($operation) {
            'routes' => ['List Atlas routes and publication settings', ''],
            'doctor' => ['Check Atlas configuration without publishing', ''],
            'preview' => ['Read an anonymous local page', '{route} {--param=*} {--format=markdown} {--locale=} {--stats} {--max-tokens=} {--model=} {--report}'],
            'generate' => ['Build approved discovery documents', '{--dry-run} {--check} {--full} {--strict} {--max-tokens=} {--max-bytes=} {--model=} {--incremental} {--queue}'],
        };
        $this->signature = "atlas:$operation $options";
        parent::__construct();
    }

    public function handle(): int
    {
        try {
            if ($this->operation === 'preview') {
                return $this->preview();
            }
            if ($this->operation === 'routes') {
                $this->table(['Name', 'URI', 'Methods', 'Formats', 'Query', 'Discovery'], app(Routes::class)->listings());

                return self::SUCCESS;
            }
            if ($this->operation === 'doctor') {
                $issues = array_unique(iterator_to_array(app(Doctor::class)->problems(), false));
                foreach ($issues as $issue) {
                    $this->diagnostic($issue);
                }
                if (! $issues) {
                    $this->info('Atlas configuration OK');
                }

                return $issues ? self::FAILURE : self::SUCCESS;
            }
            $flags = [];
            foreach (['dry-run', 'check', 'full', 'strict', 'incremental', 'queue', 'model'] as $key) {
                $flags[$key] = $this->option($key);
            }
            if ($flags['queue'] && ($flags['dry-run'] || $flags['check'])) {
                throw new InvalidArgumentException('Use --queue only for publication.');
            }
            foreach (['max-bytes', 'max-tokens'] as $key) {
                $name = str_replace('-', '_', $key);
                $flags[$name] = min(config("atlas.discovery.$name"), $this->limit($key) ?? PHP_INT_MAX);
            }
            [$ok,$messages] = app(Builder::class)->start($flags);
            foreach ($messages as $message) {
                $this->output->writeln($message, OutputInterface::OUTPUT_RAW);
            }

            return $ok ? self::SUCCESS : self::FAILURE;
        } catch (Throwable $e) {
            $this->diagnostic($e->getMessage());

            return self::FAILURE;
        }
    }

    private function limit(string $key): ?int
    {
        $limit = $this->option($key);
        if ($limit === null) {
            return null;
        }
        if (! ctype_digit($limit)) {
            throw new InvalidArgumentException("Invalid --$key");
        }

        return (int) $limit;
    }

    private function preview(): int
    {
        $params = [];
        foreach ($this->option('param') as $pair) {
            if (! str_contains($pair, '=')) {
                throw new InvalidArgumentException('Use --param=name=value');
            }
            [$key,$value] = explode('=', $pair, 2);
            $params[$key] = $value;
        }
        $result = app(Reader::class)->read($this->argument('route'), $params, $this->option('format'), $this->option('locale'));
        $estimator = app(Tokens::class)->estimator($this->option('model'));
        $tokens = $estimator->count($result['body']);
        $stats = ['tokens' => $tokens, 'bytes' => strlen($result['body']), 'counter' => $estimator->label()];
        if ($this->option('stats')) {
            $this->diagnostic(json_encode($stats + array_diff_key($result, ['body' => true]), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        }
        if ($tokens > ($this->limit('max-tokens') ?? PHP_INT_MAX)) {
            throw new InvalidArgumentException('Preview exceeds token budget.');
        }
        $this->output->getOutput()->write($this->option('report') ? json_encode($stats + $result, JSON_THROW_ON_ERROR) : $result['body'], false, OutputInterface::OUTPUT_RAW);

        return self::SUCCESS;
    }

    private function diagnostic(string $message): void
    {
        $out = $this->output->getOutput();
        if ($out instanceof ConsoleOutputInterface) {
            $out = $out->getErrorOutput();
        }
        $out->writeln($message, OutputInterface::OUTPUT_RAW);
    }
}
