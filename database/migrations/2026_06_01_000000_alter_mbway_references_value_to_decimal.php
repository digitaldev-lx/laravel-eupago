<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Store MB Way amounts as decimal instead of float.
     *
     * Float is imprecise for monetary values and can cause a legitimate
     * callback amount to fail the exact `where('value', ...)` match. All other
     * reference tables already use decimal(10, 2).
     */
    public function up(): void
    {
        Schema::table('mbway_references', function (Blueprint $table): void {
            $table->decimal('value', 10, 2)->default(0)->change();
        });
    }

    public function down(): void
    {
        Schema::table('mbway_references', function (Blueprint $table): void {
            $table->float('value', 10, 2)->default(0)->change();
        });
    }
};
