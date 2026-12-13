<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sender_id')->constrained('users');
            $table->foreignId('receiver_id')->constrained('users');
            // Money in cents (minor units): 10.50 is stored as 1050.
            $table->unsignedBigInteger('sent_amount_minor');
            $table->unsignedBigInteger('received_amount_minor');
            $table->decimal('conversion_rate', 20, 10);
            $table->string('status')->default('initiated');
            // Sent by the client with each new transfer. A retry with the same key
            // returns the first transfer instead of creating a second one.
            $table->string('idempotency_key', 64)->nullable();
            $table->timestamps();

            $table->unique(['sender_id', 'idempotency_key']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('transactions');
    }
};
