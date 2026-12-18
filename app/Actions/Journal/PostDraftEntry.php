<?php

declare(strict_types=1);

namespace App\Actions\Journal;

use App\Ledger\Events\JournalEntryPosted;
use App\Models\JournalEntry as JournalEntryModel;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use RaviStack\Ledger\Posting\Poster;

final readonly class PostDraftEntry
{
    public function __construct(
        private Poster $poster,
        private TenantContext $context,
    ) {}

    public function execute(JournalEntryModel $model): JournalEntryModel
    {
        return DB::transaction(function () use ($model): JournalEntryModel {
            // Serialise concurrent "post" clicks on the same draft.
            JournalEntryModel::query()->lockForUpdate()->findOrFail($model->id);

            $result = $this->poster->postDraft($model->id);

            event(new JournalEntryPosted($this->context->id(), $result->entryId));

            return $model->refresh();
        });
    }
}
