<?php

namespace App\Support;

use App\Models\KerjaPraktikFormGuide;

class KerjaPraktikFormGuideSlots
{
    public static function labels(): array
    {
        return [
            KerjaPraktikFormGuide::SLOT_PROPOSAL => 'Contoh Proposal KP',
            KerjaPraktikFormGuide::SLOT_HISTORY => 'Panduan/Template Surat Penolakan atau Pembatalan KP',
        ];
    }
}
