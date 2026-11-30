<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $idColumn = match (Schema::getConnection()->getDriverName()) {
            'sqlite' => 'id integer primary key autoincrement',
            default => 'id bigint unsigned not null auto_increment primary key',
        };

        DB::statement(<<<SQL
        create table seller_reviews (
            {$idColumn},
            seller_id bigint unsigned not null,
            buyer_id bigint unsigned not null,
            order_item_id bigint unsigned not null,
            rating tinyint unsigned not null,
            body text null,
            created_at datetime null,
            updated_at datetime null,
            constraint seller_reviews_rating_range check (rating between 1 and 5),
            foreign key (seller_id) references users (id) on delete cascade,
            foreign key (buyer_id) references users (id) on delete cascade,
            foreign key (order_item_id) references order_items (id) on delete cascade
        )
        SQL);

        Schema::table('seller_reviews', function (Blueprint $table): void {
            $table->unique(['order_item_id']);
            $table->index(['seller_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('seller_reviews');
    }
};
