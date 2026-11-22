<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('issues', function (Blueprint $table): void {
            $table->id();
            $table->string('sandbox_token', 40)->index();
            $table->foreignId('column_id')->constrained('columns')->cascadeOnDelete();
            $table->foreignId('assignee_id')->nullable()->constrained('members')->nullOnDelete();
            $table->string('ticket_code', 24);
            $table->string('title', 180);
            $table->text('description')->nullable();
            $table->string('type', 20)->default('feature');
            $table->string('priority', 20)->default('medium');
            $table->decimal('position', 20, 10)->default(1000.0000000000);
            $table->timestamps();

            $table->unique(['sandbox_token', 'ticket_code'], 'issues_sandbox_ticket_unique');
            $table->index(['sandbox_token', 'column_id', 'position'], 'issues_sandbox_col_pos_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('issues');
    }
};
