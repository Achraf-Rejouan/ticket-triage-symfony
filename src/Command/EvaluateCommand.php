<?php

declare(strict_types=1);

namespace App\Command;

use App\Application\Classification\LlmClient;
use App\Application\Evaluation\ConfusionMatrix;
use App\Application\Evaluation\EvaluationReport;
use App\Application\Evaluation\EvaluationRunner;
use App\Application\Evaluation\Scorer;
use App\Application\Evaluation\TicketPrediction;
use App\Domain\Enum\Category;
use App\Domain\Enum\Language;
use App\Domain\Enum\Priority;
use App\Infrastructure\Evaluation\GitRevision;
use App\Infrastructure\Evaluation\JsonlTicketLoader;
use App\Infrastructure\Evaluation\MarkdownReportWriter;
use App\Infrastructure\Llm\FakeLlmClient;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:eval',
    description: 'Evaluate the rules baseline or a real LLM on data/eval/tickets.jsonl',
)]
final class EvaluateCommand extends Command
{
    public function __construct(
        private EvaluationRunner $runner,
        private JsonlTicketLoader $loader,
        private MarkdownReportWriter $writer,
        private GitRevision $git,
        private LlmClient $llm,
        private string $projectDir,
        private string $llmBaseUrl,
        private string $llmModel,
        private string $llmTimeout,
        private string $environment,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('provider', null, InputOption::VALUE_REQUIRED, 'rules or llm', 'rules')
            ->addOption('output', null, InputOption::VALUE_REQUIRED, 'Report path, relative to the project root')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Evaluate only the first N tickets (timing probe)')
            ->addOption('model-parameters', null, InputOption::VALUE_REQUIRED, 'Parameter count recorded in the report', 'not reported')
            ->addOption('model-quantization', null, InputOption::VALUE_REQUIRED, 'Quantization recorded in the report', 'not reported');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $provider = $this->stringOption($input, 'provider') ?? 'rules';

        if (!in_array($provider, ['rules', 'llm'], true)) {
            $io->error('--provider must be "rules" or "llm".');

            return Command::FAILURE;
        }

        $modelParameters = $this->stringOption($input, 'model-parameters') ?? 'not reported';
        $modelQuantization = $this->stringOption($input, 'model-quantization') ?? 'not reported';
        $limit = $this->limit($input);

        if (false === $limit) {
            $io->error('--limit must be a positive integer.');

            return Command::FAILURE;
        }

        if ('llm' === $provider) {
            if ($this->llm instanceof FakeLlmClient) {
                $io->error('Refusing to evaluate FakeLlmClient. Run the LLM evaluation with the real provider.');

                return Command::FAILURE;
            }

            if ('' === trim($this->llmModel)) {
                $io->error('LLM_MODEL is not configured, so the real provider cannot be evaluated.');

                return Command::FAILURE;
            }
        }

        $datasetPath = $this->projectDir.'/data/eval/tickets.jsonl';

        try {
            $allTickets = $this->loader->load($datasetPath);
        } catch (\RuntimeException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        if (is_int($limit) && $limit > count($allTickets)) {
            $io->error(sprintf('--limit=%d is larger than the %d tickets in the dataset.', $limit, count($allTickets)));

            return Command::FAILURE;
        }

        $tickets = is_int($limit) ? array_slice($allTickets, 0, $limit) : $allTickets;
        $startedAt = hrtime(true);

        try {
            $run = 'rules' === $provider
                ? $this->runner->runRules($tickets)
                : $this->runner->runLlm($tickets);
        } catch (\Throwable $exception) {
            $io->error('The evaluation stopped: '.$exception->getMessage());

            return Command::FAILURE;
        }

        $wallClockMs = (hrtime(true) - $startedAt) / 1_000_000;
        $categoryLabels = array_map(static fn (Category $category): string => $category->value, Category::cases());
        $priorityLabels = array_map(static fn (Priority $priority): string => $priority->value, Priority::cases());
        $languageLabels = array_map(static fn (Language $language): string => $language->value, Language::cases());

        $truthCategories = array_map(static fn (TicketPrediction $prediction): string => $prediction->ticket->category->value, $run->predictions);
        $predictedCategories = array_map(static fn (TicketPrediction $prediction): ?string => $prediction->category?->value, $run->predictions);
        $truthPriorities = array_map(static fn (TicketPrediction $prediction): string => $prediction->ticket->priority->value, $run->predictions);
        $predictedPriorities = array_map(static fn (TicketPrediction $prediction): ?string => $prediction->priority?->value, $run->predictions);
        $truthLanguages = array_map(static fn (TicketPrediction $prediction): string => $prediction->ticket->language->value, $run->predictions);
        $predictedLanguages = array_map(static fn (TicketPrediction $prediction): ?string => $prediction->language?->value, $run->predictions);

        $categoryScore = Scorer::score('category', $truthCategories, $predictedCategories, $categoryLabels);
        $priorityScore = Scorer::score('priority', $truthPriorities, $predictedPriorities, $priorityLabels);
        $languageScore = Scorer::score('language', $truthLanguages, $predictedLanguages, $languageLabels);
        $confusionMatrix = ConfusionMatrix::build($truthCategories, $predictedCategories, $categoryLabels);

        $datasetHash = hash_file('sha256', $datasetPath);

        if (false === $datasetHash) {
            $io->error('Could not hash the evaluation dataset.');

            return Command::FAILURE;
        }

        $outputPath = $this->outputPath($input, $provider);
        $isLlm = 'llm' === $provider;

        $report = new EvaluationReport(
            $provider,
            $this->commandLine(),
            (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(DATE_ATOM),
            $this->git->full(),
            'data/eval/tickets.jsonl',
            $datasetHash,
            count($allTickets),
            count($tickets),
            is_int($limit) ? $limit : null,
            $isLlm ? $this->llmModel : 'n/a (in-process baseline)',
            $isLlm ? $modelParameters : 'n/a',
            $isLlm ? $modelQuantization : 'n/a',
            $isLlm ? $this->endpoint($this->llmBaseUrl) : 'n/a (in-process baseline)',
            $isLlm ? $this->llmTimeout.' s' : 'n/a (in-process baseline)',
            PHP_VERSION,
            $this->environment,
            $categoryScore,
            $priorityScore,
            $languageScore,
            $confusionMatrix,
            $run,
        );

        try {
            $this->writer->write($report, $outputPath);
        } catch (\RuntimeException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->title('Evaluation: '.$provider);
        $io->table(
            ['Field', 'Accuracy', 'Macro-F1', 'Correct / total'],
            [
                ['category', $this->ratio($categoryScore->accuracy), $this->ratio($categoryScore->macroF1), sprintf('%d / %d', $categoryScore->correct, $categoryScore->total)],
                ['priority', $this->ratio($priorityScore->accuracy), $this->ratio($priorityScore->macroF1), sprintf('%d / %d', $priorityScore->correct, $priorityScore->total)],
                ['language', $this->ratio($languageScore->accuracy), $this->ratio($languageScore->macroF1), sprintf('%d / %d', $languageScore->correct, $languageScore->total)],
            ],
        );
        $io->text(sprintf(
            'Tickets: %d, failed: %d, invalid outputs: %d, re-prompts: %d, fence strips: %d, wall clock: %.1f s',
            count($tickets),
            $run->failedTickets,
            $run->invalidOutputs,
            $run->reprompts,
            $run->fenceStrips,
            $wallClockMs / 1000,
        ));
        $io->success('Report written to '.$outputPath);

        return Command::SUCCESS;
    }

    private function stringOption(InputInterface $input, string $name): ?string
    {
        $value = $input->getOption($name);

        return is_string($value) ? $value : null;
    }

    /**
     * @return int|false|null the int limit, null for no limit, false for an invalid value
     */
    private function limit(InputInterface $input): int|false|null
    {
        $value = $input->getOption('limit');

        if (null === $value) {
            return null;
        }

        if (!is_string($value) || 1 !== preg_match('/^[1-9][0-9]*$/', $value)) {
            return false;
        }

        return (int) $value;
    }

    private function outputPath(InputInterface $input, string $provider): string
    {
        $option = $this->stringOption($input, 'output');

        if (null !== $option && '' !== $option) {
            return str_starts_with($option, '/') ? $option : $this->projectDir.'/'.$option;
        }

        return $this->projectDir.'/docs/evidence/eval-'.$provider.'.md';
    }

    private function endpoint(string $baseUrl): string
    {
        $baseUrl = trim($baseUrl);

        if ('' === $baseUrl) {
            return 'not configured';
        }

        $parts = parse_url($baseUrl);

        if (!is_array($parts)) {
            return 'not configured';
        }

        $host = $parts['host'] ?? null;

        if (!is_string($host)) {
            return 'not configured';
        }

        $port = $parts['port'] ?? null;

        if (is_int($port)) {
            return $host.':'.$port;
        }

        return $host;
    }

    private function commandLine(): string
    {
        $argv = $_SERVER['argv'] ?? null;

        if (!is_array($argv)) {
            return 'bin/console app:eval';
        }

        $parts = [];

        foreach ($argv as $argument) {
            if (is_string($argument)) {
                $parts[] = $argument;
            }
        }

        return implode(' ', $parts);
    }

    private function ratio(float $value): string
    {
        return number_format($value, 3, '.', '');
    }
}
