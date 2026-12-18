<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('monthly_salaries', function (Blueprint $table): void {
            $table->text('gross_salary')->change();
            $table->text('total_deductions')->change();
            $table->text('net_salary')->change();
        });

        DB::table('monthly_salaries')
            ->orderBy('id')
            ->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    $updates = [];

                    foreach (['gross_salary', 'total_deductions', 'net_salary'] as $column) {
                        $value = $row->{$column};
                        if ($value !== null && is_numeric($value)) {
                            $updates[$column] = Crypt::encryptString(
                                number_format(round((float) $value, 2), 2, '.', ''),
                            );
                        }
                    }

                    if ($updates !== []) {
                        DB::table('monthly_salaries')->where('id', $row->id)->update($updates);
                    }
                }
            });

        Schema::table('monthly_salary_histories', function (Blueprint $table): void {
            $table->longText('old_values')->nullable()->change();
            $table->longText('new_values')->change();
        });

        DB::table('monthly_salary_histories')
            ->orderBy('id')
            ->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    $updates = [];

                    foreach (['old_values', 'new_values'] as $column) {
                        $raw = $row->{$column};
                        if (! is_string($raw) || $raw === '') {
                            continue;
                        }

                        $decoded = json_decode($raw, true);
                        if (is_array($decoded)) {
                            $updates[$column] = Crypt::encryptString(
                                json_encode($decoded, JSON_THROW_ON_ERROR),
                            );
                        }
                    }

                    if ($updates !== []) {
                        DB::table('monthly_salary_histories')->where('id', $row->id)->update($updates);
                    }
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('monthly_salaries')
            ->orderBy('id')
            ->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    $updates = [];

                    foreach (['gross_salary', 'total_deductions', 'net_salary'] as $column) {
                        $value = $row->{$column};
                        if (is_string($value) && $value !== '' && ! is_numeric($value)) {
                            $updates[$column] = number_format(
                                round((float) Crypt::decryptString($value), 2),
                                2,
                                '.',
                                '',
                            );
                        }
                    }

                    if ($updates !== []) {
                        DB::table('monthly_salaries')->where('id', $row->id)->update($updates);
                    }
                }
            });

        Schema::table('monthly_salaries', function (Blueprint $table): void {
            $table->decimal('gross_salary', 12, 2)->change();
            $table->decimal('total_deductions', 12, 2)->default(0)->change();
            $table->decimal('net_salary', 12, 2)->change();
        });

        DB::table('monthly_salary_histories')
            ->orderBy('id')
            ->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    $updates = [];

                    foreach (['old_values', 'new_values'] as $column) {
                        $raw = $row->{$column};
                        if (! is_string($raw) || $raw === '' || is_array(json_decode($raw, true))) {
                            continue;
                        }

                        $updates[$column] = Crypt::decryptString($raw);
                    }

                    if ($updates !== []) {
                        DB::table('monthly_salary_histories')->where('id', $row->id)->update($updates);
                    }
                }
            });

        Schema::table('monthly_salary_histories', function (Blueprint $table): void {
            $table->json('old_values')->nullable()->change();
            $table->json('new_values')->change();
        });
    }
};
