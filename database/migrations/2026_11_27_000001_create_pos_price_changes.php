<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('pos_price_devices', function (Blueprint $table) {
            $table->foreignId('business_id')->primary()->constrained()->cascadeOnDelete();
            $table->foreignId('pos_device_id')->constrained()->cascadeOnDelete();
            $table->timestamp('last_contact_at');
        });

        Schema::create('pos_price_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('menu_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_user_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('command_uuid')->unique();
            $table->uuid('unit_uuid');
            $table->string('currency', 16);
            $table->decimal('expected_price', 18, 4);
            $table->decimal('new_price', 18, 4);
            $table->string('status', 16);
            $table->timestamps();
            $table->index(['business_id', 'status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_price_changes');
        Schema::dropIfExists('pos_price_devices');
    }
};
