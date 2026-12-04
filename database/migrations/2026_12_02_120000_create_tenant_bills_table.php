<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_bills', function (Blueprint $table) {
            $table->increments('bill_id');
            $table->unsignedInteger('tenancy_id');
            $table->string('bill_type', 40);
            $table->decimal('amount', 10, 2);
            $table->date('due_date')->index();
            $table->string('description', 300)->nullable();
            $table->enum('status', ['Pending', 'Paid'])->default('Pending')->index();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->foreign('tenancy_id')->references('tenant_id')->on('tenants')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_bills');
    }
};
