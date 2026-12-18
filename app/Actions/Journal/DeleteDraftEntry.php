<?php

declare(strict_types=1);

namespace App\Actions\Journal;

use App\Models\JournalEntry as JournalEntryModel;
use Illuminate\Support\Facades\DB;
use RaviStack\Ledger\Exceptions\EntryNotDraft;

/**
 * Drafts may be deleted freely (FR-2.2); posted entries never (§3 inv. 2).
 */
final class DeleteDraftEntry
{
    public function execute(JournalEntryModel $model): void
    {
        DB::transaction(function () use ($model): void {
            $locked = JournalEntryModel::query()->lockForUpdate()->findOrFail($model->id);

            if ($locked->isPosted()) {
                throw new EntryNotDraft($locked->id);
            }

            $locked->lines()->delete();
            $locked->delete();
        });
    }
}
