<?php

namespace App\Support;

/**
 * Photos of the move-in checklist (Phase B). Same private storage and rules as repair photos (MaintenancePhotos):
 * never a public address, JPEGs re-encoded on upload so their EXIF data (place, phone) is dropped, in their own folder.
 */
class ChecklistPhotos extends MaintenancePhotos
{
    protected static function folder(): string
    {
        return 'checklists';
    }
}
