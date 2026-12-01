<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('pos_catalog_device_contacts', function (Blueprint $table) {
            $table->foreignId('business_id')->primary()->constrained()->cascadeOnDelete();
            $table->foreignId('pos_device_id')->constrained()->cascadeOnDelete();
            $table->string('currency', 16);
            $table->timestamp('last_contact_at');
        });
        Schema::create('pos_catalog_creations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_user_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('request_uuid');
            $table->uuid('product_uuid')->unique();
            $table->uuid('unit_uuid')->unique();
            $table->string('name');
            $table->string('category');
            $table->string('currency', 16);
            $table->decimal('price', 18, 4);
            $table->string('status', 16);
            $table->timestamps();
            $table->unique(['business_id', 'request_uuid']);
            $table->index(['business_id', 'status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_catalog_creations');
        Schema::dropIfExists('pos_catalog_device_contacts');
    }
};
