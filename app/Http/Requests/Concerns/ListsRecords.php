<?php

declare(strict_types=1);

namespace App\Http\Requests\Concerns;

/**
 * §7: lists paginate with page and per_page (≤ 200) and accept sort.
 */
trait ListsRecords
{
    /**
     * @param  list<string>  $sortable
     * @return array<string, list<mixed>>
     */
    protected function listRules(array $sortable): array
    {
        $sorts = [];
        foreach ($sortable as $column) {
            $sorts[] = $column;
            $sorts[] = '-'.$column;
        }

        return [
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
            'sort' => ['nullable', 'in:'.implode(',', $sorts)],
            'q' => ['nullable', 'string', 'max:255'],
        ];
    }
}
