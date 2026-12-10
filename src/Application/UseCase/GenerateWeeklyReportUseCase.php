<?php

declare(strict_types=1);

namespace App\Application\UseCase;

use App\Application\Dto\ReportRequest;
use App\Application\Dto\ReportResult;
use App\Application\Exception\InvalidRequestException;
use App\Application\Port\ClockInterface;
use App\Application\Port\CommitQuery;
use App\Application\Port\GitRepositoryInterface;
use App\Application\Port\VaultWriterInterface;
use App\Application\Service\Markdown\WeeklyReportComposer;
use App\Domain\Git\Commit;
use App\Domain\Module\ModuleResolver;
use App\Domain\Report\WeeklyReport;
use App\Domain\Shared\InvalidValueException;
use App\Domain\Time\DateRange;
use DateInterval;
use DateTimeImmutable;

/**
 * Genera <Bóveda>/Bitacoras/Reporte-AAAA-MM-DD.md con el avance del periodo (por defecto,
 * lunes a viernes de la semana actual) en lenguaje no técnico, agrupado por día y módulo.
 */
final readonly class GenerateWeeklyReportUseCase
{
    /**
     * Días de historial previos al periodo que se usan para agrupar mejor los commits en módulos.
     */
    public const CONTEXT_DAYS = 90;

    public function __construct(
        private GitRepositoryInterface $git,
        private VaultWriterInterface $vault,
        private ClockInterface $clock,
        private WeeklyReportComposer $composer = new WeeklyReportComposer(),
    ) {
    }

    public function execute(ReportRequest $request): ReportResult
    {
        $context = $request->context;
        $config = $context->config;
        $now = $this->clock->now();
        $range = $this->range($request->from, $request->to, $now);

        $commits = [];
        if ($this->git->hasCommits($context->repositoryPath)) {
            $since = $range->start()->sub(new DateInterval(sprintf('P%dD', self::CONTEXT_DAYS)))->format('Y-m-d');
            $commits = $this->git->log($context->repositoryPath, new CommitQuery(since: $since, allBranches: true));
        }

        $grouping = (new ModuleResolver($config->groupingPolicy()))->group($commits);

        if ($request->author !== null && trim($request->author) !== '') {
            $author = trim($request->author);
            $commits = array_values(array_filter($commits, static fn (Commit $c): bool => $c->isAuthoredBy($author)));
        }

        $report = WeeklyReport::build($config->projectName, $range, $commits, $grouping);
        $note = $this->composer->compose($config, $report, $now);

        return new ReportResult(
            $report,
            $note->path,
            $this->vault->writeNote($context->vaultPath, $note),
            $this->composer->plainText($report),
        );
    }

    private function range(?string $from, ?string $to, DateTimeImmutable $now): DateRange
    {
        $timezone = $now->getTimezone();
        $from = $from !== null && trim($from) !== '' ? trim($from) : null;
        $to = $to !== null && trim($to) !== '' ? trim($to) : null;

        try {
            return match (true) {
                $from !== null && $to !== null => DateRange::fromStrings($from, $to, $timezone),
                $from !== null => DateRange::between(
                    DateRange::parseDay($from, $timezone),
                    DateRange::parseDay($from, $timezone)->add(new DateInterval('P6D')),
                ),
                $to !== null => DateRange::between(
                    DateRange::parseDay($to, $timezone)->sub(new DateInterval('P6D')),
                    DateRange::parseDay($to, $timezone),
                ),
                default => DateRange::workWeekOf($now),
            };
        } catch (InvalidValueException $exception) {
            throw InvalidRequestException::because($exception->getMessage());
        }
    }
}
