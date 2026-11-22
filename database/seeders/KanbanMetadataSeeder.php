<?php

namespace Database\Seeders;

use App\Models\Column;
use App\Models\Member;
use Illuminate\Database\Seeder;

class KanbanMetadataSeeder extends Seeder
{
    public function run(): void
    {
        $columns = [
            ['slug' => 'backlog', 'name' => 'Backlog', 'sort_order' => 1],
            ['slug' => 'in-progress', 'name' => 'In Progress', 'sort_order' => 2],
            ['slug' => 'review', 'name' => 'Review', 'sort_order' => 3],
            ['slug' => 'done', 'name' => 'Done', 'sort_order' => 4],
        ];

        foreach ($columns as $column) {
            Column::query()->updateOrCreate(
                ['slug' => $column['slug']],
                ['name' => $column['name'], 'sort_order' => $column['sort_order']]
            );
        }

        $members = [
            ['name' => 'Mukrim Rahman', 'role' => 'Full-Stack Engineer', 'avatar_color' => '#1D4ED8'],
            ['name' => 'Nadia Putri', 'role' => 'Backend Engineer', 'avatar_color' => '#0F766E'],
            ['name' => 'Raka Pratama', 'role' => 'Frontend Vue Dev', 'avatar_color' => '#7C3AED'],
            ['name' => 'Dimas Wijaya', 'role' => 'DevOps & SRE', 'avatar_color' => '#B45309'],
            ['name' => 'Siti Rahma', 'role' => 'QA Automation', 'avatar_color' => '#BE185D'],
        ];

        foreach ($members as $member) {
            Member::query()->updateOrCreate(
                ['name' => $member['name']],
                ['role' => $member['role'], 'avatar_color' => $member['avatar_color']]
            );
        }
    }
}
