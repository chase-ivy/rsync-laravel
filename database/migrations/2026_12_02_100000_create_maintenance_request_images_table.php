<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenance_request_images', function (Blueprint $table) {
            $table->increments('image_id');
            $table->unsignedInteger('request_id')->index();
            $table->string('filename', 255)->unique();
            $table->string('mime_type', 100);
            $table->unsignedInteger('file_size');
            $table->timestamp('created_at')->useCurrent();
            $table->foreign('request_id')->references('request_id')->on('maintenance_requests')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_request_images');
    }
};
