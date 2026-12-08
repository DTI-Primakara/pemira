<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RolesSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Role::create(['nama_roles' => 'Super Admin']);
        Role::create(['nama_roles' => 'Admin']);
        Role::create(['nama_roles' => 'Peserta']);
    }
}
