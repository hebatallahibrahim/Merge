<?php

declare(strict_types=1);

use App\Domain\Implementer\Support\PartnerCodes;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Partners and their agreements get codes, as the client asked
 * (PRT-PAK-001, AGR-PAK-001-2026-01).
 *
 * An agreement used to be a line of text repeated on each agreed rate.
 * It becomes a record of its own, so it can carry a code and its term,
 * and the team can be warned before it runs out. Existing rates are
 * grouped into agreements by partner, wording and term, so an MoU that
 * covers four rates becomes one agreement, not four.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('implementers', function (Blueprint $table) {
            $table->string('code', 20)->nullable()->unique()->after('id');
        });

        Schema::create('implementer_agreements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('implementer_id')->constrained()->cascadeOnDelete();
            $table->string('code', 30)->unique();
            $table->string('title')->nullable();
            $table->date('valid_from');
            $table->date('valid_to');

            // Set once the two-month renewal warning has gone out, so it
            // goes out once per term. Cleared when the end date moves.
            $table->timestamp('renewal_notified_at')->nullable();
            $table->timestamps();

            $table->index(['implementer_id', 'valid_to']);
        });

        Schema::table('implementer_prices', function (Blueprint $table) {
            $table->foreignId('agreement_id')->nullable()->after('implementer_id')
                ->constrained('implementer_agreements')->nullOnDelete();
        });

        $codes = new PartnerCodes;

        foreach (DB::table('implementers')->orderBy('id')->pluck('id') as $id) {
            DB::table('implementers')->where('id', $id)->update(['code' => $codes->nextPartnerCode((int) $id)]);
        }

        $groups = DB::table('implementer_prices')
            ->select('implementer_id', 'agreement_reference', 'valid_from', 'valid_to')
            ->distinct()
            ->orderBy('implementer_id')->orderBy('valid_from')
            ->get();

        foreach ($groups as $group) {
            $agreementId = DB::table('implementer_agreements')->insertGetId([
                'implementer_id' => $group->implementer_id,
                'code' => $codes->nextAgreementCode((int) $group->implementer_id, (string) $group->valid_from),
                'title' => $group->agreement_reference,
                'valid_from' => $group->valid_from,
                'valid_to' => $group->valid_to,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('implementer_prices')
                ->where('implementer_id', $group->implementer_id)
                ->where('valid_from', $group->valid_from)
                ->where('valid_to', $group->valid_to)
                ->when(
                    $group->agreement_reference === null,
                    fn ($q) => $q->whereNull('agreement_reference'),
                    fn ($q) => $q->where('agreement_reference', $group->agreement_reference),
                )
                ->update(['agreement_id' => $agreementId]);
        }
    }

    public function down(): void
    {
        Schema::table('implementer_prices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('agreement_id');
        });

        Schema::dropIfExists('implementer_agreements');

        Schema::table('implementers', function (Blueprint $table) {
            $table->dropUnique(['code']);
            $table->dropColumn('code');
        });
    }
};
