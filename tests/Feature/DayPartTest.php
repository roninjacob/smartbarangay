<?php

namespace Tests\Feature;

use App\Support\DayPart;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DayPartTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public static function times(): array
    {
        return [
            'before sunrise' => ['05:59', DayPart::NIGHT],
            'morning' => ['06:00', DayPart::DAY],
            'late afternoon' => ['17:59', DayPart::DAY],
            'evening' => ['18:00', DayPart::NIGHT],
            'midnight' => ['00:00', DayPart::NIGHT],
        ];
    }

    #[DataProvider('times')]
    public function test_the_sign_in_page_follows_philippine_time(string $time, string $part): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-15 '.$time, 'Asia/Manila'));

        $this->get(route('login'))->assertOk()->assertSee('data-daypart="'.$part.'"', false);
    }
}
