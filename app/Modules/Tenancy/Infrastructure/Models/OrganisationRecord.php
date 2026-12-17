<?php

namespace App\Modules\Tenancy\Infrastructure\Models;

/** Fixed mapping; never use a request value as a SQL table or column. */
final class OrganisationRecord
{
    public const TYPES = [
        'entities' => ['table' => 'legal_entities', 'label' => 'Legal entity', 'name' => 'legal_name', 'parent' => null],
        'sites' => ['table' => 'sites', 'label' => 'Manufacturing site', 'name' => 'name', 'parent' => 'legal_entity_id'],
        'warehouses' => ['table' => 'warehouses', 'label' => 'Warehouse', 'name' => 'name', 'parent' => 'site_id'],
    ];

    public static function type(string $kind): array
    {
        return self::TYPES[$kind] ?? abort(404);
    }
}
