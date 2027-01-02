<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Databases that were filled before the starter data was corrected still have the old details.
return new class extends Migration
{
    private const CORRECTIONS = [
        ['Royal Ontario Museum', 'url', 'www.rom.on.ca', 'https://www.rom.on.ca'],
        ['CN Tower', 'url', 'www.cntower.ca', 'https://www.cntower.ca'],
        [
            'CN Tower', 'image',
            'https://www.cntower.ca/sites/default/files/styles/twitter_large_image/public/images/explore-cn-tower%20.jpg.webp?itok=-Jy7_r4f',
            'https://upload.wikimedia.org/wikipedia/commons/thumb/8/8a/Toronto_Skyline_March_2023_35.jpg/1920px-Toronto_Skyline_March_2023_35.jpg',
        ],
        ['Art Gallery of Ontario', 'url', 'https://www.ripleyaquariums.com/canada', 'https://ago.ca'],
        ['Art Gallery of Ontario', 'telephone', '6473513474', '4169796648'],
        ["Ripley's Aquarium of Canada", 'url', 'https://ago.ca', 'https://www.ripleys.com/attractions/ripleys-aquarium-of-canada'],
        ["Ripley's Aquarium of Canada", 'telephone', '4169796648', '6473513474'],
    ];

    public function up(): void
    {
        foreach (self::CORRECTIONS as [$name, $column, $wrong, $right]) {
            DB::table('attractions')->where('name', $name)->where($column, $wrong)->update([$column => $right]);
        }
    }

    public function down(): void
    {
        // The old details were wrong, so there is nothing to bring back.
    }
};
