<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One photo of a repair request (`maintenance_request_images`). The file itself is private:
 * see App\Support\MaintenancePhotos and MaintenanceImageController (who may open it).
 */
class MaintenanceRequestImage extends Model
{
    protected $table = 'maintenance_request_images';

    protected $primaryKey = 'image_id';

    public $timestamps = false;

    protected $fillable = ['request_id', 'filename', 'mime_type', 'file_size', 'created_at'];

    protected function casts(): array
    {
        return [
            'request_id' => 'integer',
            'file_size' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function maintenanceRequest(): BelongsTo
    {
        return $this->belongsTo(MaintenanceRequest::class, 'request_id', 'request_id');
    }

    /** The protected address of the photo (checks who is asking). */
    public function url(): string
    {
        return route('maintenance.images.show', $this->image_id);
    }
}
