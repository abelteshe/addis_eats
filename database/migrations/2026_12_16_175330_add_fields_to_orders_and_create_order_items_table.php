<?php

declare(strict_types=1);

use App\Enum\OrderStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->foreignId('user_id')->after('id')->constrained()->cascadeOnDelete();
            $table->foreignId('restaurant_id')->after('user_id')->constrained()->restrictOnDelete();
            $table->string('status', 32)->default(OrderStatus::Placed->value)->after('restaurant_id')->index();
            $table->string('delivery_area', 120)->after('status');
            $table->unsignedInteger('total_amount')->default(0)->after('delivery_area');
            $table->text('notes')->nullable()->after('total_amount');

            $table->index(['restaurant_id', 'status']);
        });

        Schema::create('order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('dish_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('quantity');
            $table->unsignedInteger('unit_price');
            $table->unsignedInteger('line_total');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex(['restaurant_id', 'status']);
            $table->dropConstrainedForeignId('restaurant_id');
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn(['status', 'delivery_area', 'total_amount', 'notes']);
        });
    }
};
