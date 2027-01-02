<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attractions', function (Blueprint $table) {
            // Only imported places have this. It finds the same place again on another database.
            $table->string('wikidata_id')->nullable()->unique();
            // The Wikipedia article a description came from, which its licence says to credit.
            $table->text('source_url')->nullable();
        });

        Schema::create('attraction_drafts', function (Blueprint $table) {
            $table->id();
            $table->string('wikidata_id')->unique();
            $table->foreignId('attraction_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status')->default('pending'); // pending, published or rejected
            $table->string('city');
            $table->string('kind');
            $table->unsignedInteger('languages');
            $table->string('name');
            $table->string('name_fr')->nullable();
            $table->text('description');
            $table->text('description_fr')->nullable();
            $table->double('latitude');
            $table->double('longitude');
            $table->text('address')->nullable();
            $table->string('postal_code')->nullable();
            $table->text('url')->nullable();
            $table->text('source_url');
            $table->text('image')->nullable();
            $table->text('image_artist')->nullable();
            $table->string('image_licence')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attraction_drafts');
        Schema::table('attractions', function (Blueprint $table) {
            $table->dropUnique(['wikidata_id']);
            $table->dropColumn(['wikidata_id', 'source_url']);
        });
    }
};
