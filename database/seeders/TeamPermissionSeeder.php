<?php
namespace Database\Seeders;
use Illuminate\Database\Seeder;
use App\Modules\Tenancy\Application\Services\TeamCatalogue;
final class TeamPermissionSeeder extends Seeder
{
    public function run(): void { app(TeamCatalogue::class)->seed(); }
}
