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
        Schema::table('contract_templates', function (Blueprint $table) {
            $table->string('original_file_path')->nullable()->after('file_path');
            $table->json('fields')->nullable()->after('original_file_path');
        });

        foreach (DB::table('contract_templates')->get() as $template) {
            $placeholders = json_decode((string) $template->placeholders, true) ?? [];
            $fields = array_map(
                fn (string $name): array => [
                    'name' => $name,
                    'label' => str($name)->replace('_', ' ')->headline()->toString(),
                    'type' => 'text',
                    'sample_text' => null,
                ],
                $placeholders,
            );

            DB::table('contract_templates')->where('id', $template->id)->update([
                'original_file_path' => $template->file_path,
                'fields' => json_encode($fields),
            ]);
        }

        Schema::table('contract_templates', function (Blueprint $table) {
            $table->dropColumn('placeholders');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('contract_templates', function (Blueprint $table) {
            $table->json('placeholders')->nullable()->after('file_path');
        });

        foreach (DB::table('contract_templates')->get() as $template) {
            $fields = json_decode((string) $template->fields, true) ?? [];
            $placeholders = array_values(array_map(
                fn (array $field): string => $field['name'],
                $fields,
            ));

            DB::table('contract_templates')->where('id', $template->id)->update([
                'placeholders' => json_encode($placeholders),
            ]);
        }

        Schema::table('contract_templates', function (Blueprint $table) {
            $table->dropColumn(['original_file_path', 'fields']);
        });
    }
};
