<?php

declare(strict_types=1);

namespace App\Application\UseCase;

use App\Application\Dto\InboxItemResult;
use App\Application\Dto\InboxRequest;
use App\Application\Dto\InboxResult;
use App\Application\Port\ClockInterface;
use App\Application\Port\ProgressReporterInterface;
use App\Application\Port\VaultReaderInterface;
use App\Application\Port\VaultWriterInterface;
use App\Application\Progress\NullProgressReporter;
use App\Application\Service\VaultLayout;
use App\Domain\Inbox\DraftNote;
use App\Domain\Inbox\DraftNoteFormatter;
use App\Domain\Note\NotePath;

/**
 * Procesa las notas crudas de Borradores/ e Inbox/: las limpia, estructura y enlaza, y deja el
 * resultado en Notas-Procesadas/. El original se archiva en .git-obsidian/ (nunca se pierde).
 */
final readonly class FormatInboxNotesUseCase
{
    public function __construct(
        private VaultReaderInterface $reader,
        private VaultWriterInterface $writer,
        private ClockInterface $clock,
        private DraftNoteFormatter $formatter = new DraftNoteFormatter(),
    ) {
    }

    public function execute(
        InboxRequest $request,
        ProgressReporterInterface $progress = new NullProgressReporter(),
    ): InboxResult {
        $vault = $request->context->vaultPath;
        $layout = new VaultLayout($request->context->config);
        $now = $this->clock->now();

        $drafts = [];
        $scanned = [];
        foreach ($layout->inboxFolders() as $folder) {
            $scanned[] = $folder;
            foreach ($this->reader->listNotes($vault, $folder) as $path) {
                $drafts[] = $path;
            }
        }

        $items = [];
        $progress->start(count($drafts), 'Procesando notas');

        foreach ($drafts as $path) {
            $parsed = $this->reader->readNote($vault, $path);

            if ($parsed === null || trim($parsed->body) === '') {
                $items[] = new InboxItemResult($path, InboxItemResult::SKIPPED, reason: 'nota vacía o ilegible');
                $progress->advance($path);
                continue;
            }

            $formatted = $this->formatter->format(
                new DraftNote($path, $parsed->body, $parsed->frontmatter, $parsed->modifiedAt),
                $now,
            );

            if ($request->dryRun) {
                $items[] = new InboxItemResult(
                    $path,
                    InboxItemResult::PREVIEW,
                    NotePath::join($layout->processedFolder(), $formatted->fileName),
                    $formatted->title,
                    $formatted->concepts,
                    $formatted->diagrams,
                );
                $progress->advance($path);
                continue;
            }

            $target = $this->writer->createNote(
                $vault,
                NotePath::join($layout->processedFolder(), $formatted->fileName),
                $formatted->frontmatter,
                $formatted->body,
            );
            $archived = $this->writer->moveNote(
                $vault,
                $path,
                NotePath::join($layout->archiveFolder($now), basename($path)),
            );

            $items[] = new InboxItemResult(
                $path,
                InboxItemResult::PROCESSED,
                $target,
                $formatted->title,
                $formatted->concepts,
                $formatted->diagrams,
                $archived,
            );
            $progress->advance($path);
        }

        $progress->finish();

        return new InboxResult($items, $scanned);
    }
}
