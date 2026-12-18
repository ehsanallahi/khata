<?php

declare(strict_types=1);

namespace App\Tenancy\Exceptions;

use Illuminate\Database\Eloquent\Model;
use LogicException;

final class CrossTenantWrite extends LogicException
{
    public static function onCreate(Model $model, int $given, int $current): self
    {
        return new self(sprintf(
            'Refusing to create %s for tenant %d while acting as tenant %d.',
            $model::class,
            $given,
            $current,
        ));
    }

    public static function onReassign(Model $model): self
    {
        return new self(sprintf(
            'Refusing to change tenant_id on %s #%s; rows never move between tenants.',
            $model::class,
            (string) $model->getKey(),
        ));
    }
}
