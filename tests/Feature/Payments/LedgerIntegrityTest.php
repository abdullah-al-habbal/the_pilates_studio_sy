<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use App\Models\PaymentEntry;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Finder\Finder;

final class LedgerIntegrityTest extends PaymentTestCase
{
    private function entry(array $overrides = []): array
    {
        return [
            'direction' => 'in', 'payable_type' => 'booking', 'payable_id' => 1,
            'currency_id' => $this->usd->id, 'currency_code' => 'USD', 'decimal_places' => 2,
            'amount' => 10, 'rate_applied' => '1.00000000', 'rate_source' => 'system',
            'is_legacy' => 0, 'rate_incomplete' => 0, 'occurred_at' => now(), 'created_at' => now(),
            ...$overrides,
        ];
    }

    #[Test]
    public function entries_are_append_only(): void
    {
        $entry = PaymentEntry::create($this->entry());

        try {
            $entry->update(['amount' => 99]);
            $this->fail('update must be blocked');
        } catch (\LogicException) {
            $this->addToAssertionCount(1);
        }

        $this->expectException(\LogicException::class);
        $entry->delete();
    }

    #[Test]
    public function the_database_rejects_invalid_rows(): void
    {
        $bad = [
            ['amount' => 0],
            ['direction' => 'sideways'],
            ['rate_applied' => null, 'rate_incomplete' => 0],
            ['rate_applied' => '0', 'rate_incomplete' => 0],
            ['rate_applied' => '1.00000000', 'rate_incomplete' => 1],
        ];

        foreach ($bad as $i => $override) {
            try {
                DB::table('payment_entries')->insert($this->entry($override + ['payable_id' => 100 + $i]));
                $this->fail('row ' . $i . ' should have been rejected: ' . json_encode($override));
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    #[Test]
    public function one_line_per_currency_per_payable_is_enforced_by_the_database(): void
    {
        DB::table('payment_entries')->insert($this->entry());

        $this->expectException(QueryException::class);
        DB::table('payment_entries')->insert($this->entry());
    }

    #[Test]
    public function the_finance_classes_never_use_float_or_rounding_arithmetic(): void
    {
        $forbidden = '/\(float\)|floatval\(|\bround\(|\bfloor\(|\bceil\(|\bintdiv\(.*\/|\bPHP_FLOAT/';
        $violations = [];

        foreach ((new Finder)->files()->in(app_path('Services/Finance/Payments'))->name('*.php') as $file) {
            // ExactMath::floatToString legitimately receives a float INPUT from request JSON.
            foreach (explode("\n", $file->getContents()) as $n => $line) {
                if (preg_match($forbidden, $line) === 1 && ! str_contains($line, 'floor to')) {
                    $violations[] = $file->getFilename() . ':' . ($n + 1) . ' ' . trim($line);
                }
            }
        }

        $this->assertSame([], $violations);
    }

    #[Test]
    public function the_verify_command_passes_on_a_clean_ledger_and_fails_on_a_tampered_one(): void
    {
        $this->assign([$this->line($this->usd, 100), $this->line($this->syp, 750000)])->assertCreated();
        $this->artisan('finance:verify-payments')->assertSuccessful();

        // Tamper (raw SQL bypasses the model guard): the purchase is now worth 1 USD more than its price.
        DB::table('payment_entries')->where('currency_code', 'USD')->update(['amount' => 101]);

        $this->artisan('finance:verify-payments')->assertFailed();
    }
}
