<?php

namespace Solspace\Freeform\migrations;

use CraftCms\Cms\Database\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class m261215_190000_PreserveExistingSavedForms extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('freeform_saved_forms', 'countsTowardSessionLimit')) {
            Schema::table('freeform_saved_forms', static function (Blueprint $table): void {
                $table->boolean('countsTowardSessionLimit')->nullable();
            });
        }
    }
}
