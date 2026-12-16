<?php

namespace Database\Seeders;

use App\Modules\Tenancy\Application\Services\TeamCatalogue;
use Illuminate\Database\Seeder;

final class TeamPermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(TeamCatalogue::class)->seed();
    }
}
