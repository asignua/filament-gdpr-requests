<?php

declare(strict_types=1);

namespace Asignua\FilamentGdprRequests\Tests\Feature;

use Asignua\FilamentGdprRequests\Enums\RequestType;
use Asignua\FilamentGdprRequests\GdprRequests;
use Asignua\FilamentGdprRequests\Services\RequestService;
use Asignua\FilamentGdprRequests\Tests\TestCase;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;

/**
 * Apps that call Date::use(CarbonImmutable::class) get immutable dates from every cast (GitHub issue #1).
 */
class ImmutableDatesTest extends TestCase
{
    protected function setUp(): void
    {
        Date::use(CarbonImmutable::class);

        parent::setUp();
    }

    public function test_deadlines_work_with_immutable_dates(): void
    {
        $this->travelTo('2026-01-31 09:00:00');
        $dpo = $this->user();

        $request = GdprRequests::submit(RequestType::Access, 'a@customer.example');

        $this->assertInstanceOf(CarbonImmutable::class, $request->refresh()->due_at);
        $this->assertSame('2026-02-28 23:59:59', $request->effectiveDueAt()->format('Y-m-d H:i:s'));
        $this->assertFalse($request->isOverdue());
        $this->assertTrue($request->canExtend());

        app(RequestService::class)->extend($request, 2, 'complex request', $dpo);

        $this->assertSame('2026-04-30 23:59:59', $request->refresh()->effectiveDueAt()->format('Y-m-d H:i:s'));

        $this->travelTo('2026-05-01 00:00:00');
        $this->assertTrue($request->refresh()->isOverdue());
    }
}
