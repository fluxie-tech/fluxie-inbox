<?php

declare(strict_types=1);

namespace App\Services\Media;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/** Onde a mídia das conversas fica guardada. */
final class MediaDisk
{
    /** O disco onde ficam os anexos (`config/media.php`). */
    public static function get(): Filesystem
    {
        return Storage::disk(config()->string('media.disk'));
    }
}
