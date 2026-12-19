<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Ledger\Queries\AccountNode;
use App\Support\MoneyFormatter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;

/**
 * An account with its derived balance (FR-1.5). In the tree format,
 * `children` holds the sub-accounts as nested resource objects.
 *
 * @property-read AccountNode $resource
 */
final class AccountResource extends JsonApiResource
{
    public function toType(Request $request): string
    {
        return 'accounts';
    }

    public function toId(Request $request): string
    {
        return (string) $this->resource->account->id;
    }

    /**
     * @return array<string, mixed>
     */
    public function toAttributes(Request $request): array
    {
        $node = $this->resource;
        $account = $node->account;

        $attributes = [
            'code' => $account->code,
            'name' => $account->name,
            'type' => $account->type->value,
            'subtype' => $account->subtype,
            'parent_id' => $account->parent_id,
            'currency' => $account->currency,
            'is_postable' => $account->is_postable,
            'is_archived' => $account->is_archived,
            // Derived: flagged postable and no children (FR-1.3).
            'postable' => $node->postable(),
            'is_system' => $node->isSystem,
            'has_children' => $node->hasChildren,
            'depth' => $node->depth,
            'balance' => MoneyFormatter::toArray($node->balance),
        ];

        if ($node->children !== null) {
            $attributes['children'] = array_map(
                fn (AccountNode $child): array => (new self($child))->resolveResourceData($request),
                $node->children,
            );
        }

        return $attributes;
    }
}
