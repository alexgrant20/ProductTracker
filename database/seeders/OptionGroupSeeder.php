<?php

namespace Database\Seeders;

use App\Models\OptionGroup;
use Illuminate\Database\Seeder;

class OptionGroupSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $group = OptionGroup::firstOrCreate(['name' => 'Sugar level']);
        if ($group->options()->doesntExist()) {
            foreach (['No', 'Low', 'Normal'] as $name) {
                $group->options()->create(['name' => $name, 'is_default' => $name === 'Normal']);
            }
        }
    }
}
