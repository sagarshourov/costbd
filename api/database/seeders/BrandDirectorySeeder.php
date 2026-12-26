<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class BrandDirectorySeeder extends Seeder
{
    public function run(): void
    {
        $rows = json_decode(file_get_contents(__DIR__.'/brands.json'), true, 16, JSON_THROW_ON_ERROR);
        DB::transaction(function () use ($rows) {
            foreach ($rows as $row) {
                $existing = DB::table('brands')->where('name', $row['name'])->lockForUpdate()->first();
                if ($existing) {
                    if (!$existing->logo && $row['logo']) {
                        DB::table('brands')->where('id', $existing->id)
                            ->update(['logo'=>$row['logo'],'updated_at'=>now()]);
                    }
                    continue;
                }
                if (DB::table('brands')->where('slug', $row['slug'])->exists()) continue;
                DB::table('brands')->insert($row + ['active'=>true,'created_at'=>now(),'updated_at'=>now()]);
            }
        });
    }
}
