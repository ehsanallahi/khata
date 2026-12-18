<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * A minimal tenant-owned model used to test the tenancy layer before any real
 * tenant-owned domain model exists. Its tables live only inside a test
 * transaction (see ProbeSchema).
 *
 * @property int $id
 * @property string $label
 */
final class Probe extends Model
{
    use BelongsToTenant;

    protected $table = 'probes';

    protected $fillable = ['label', 'tenant_id'];
}
