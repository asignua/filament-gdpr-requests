<?php

declare(strict_types=1);

namespace Asignua\FilamentGdprRequests\Tests\Feature;

use Asignua\FilamentGdprRequests\DataMap\Erase;
use Asignua\FilamentGdprRequests\DataMap\PersonalData;
use Asignua\FilamentGdprRequests\DataMap\PersonalDataRegistry;
use Asignua\FilamentGdprRequests\DataMap\Rule;
use Asignua\FilamentGdprRequests\Enums\RequestStatus;
use Asignua\FilamentGdprRequests\Enums\RequestType;
use Asignua\FilamentGdprRequests\Exceptions\GdprException;
use Asignua\FilamentGdprRequests\GdprRequests;
use Asignua\FilamentGdprRequests\Models\GdprRequest;
use Asignua\FilamentGdprRequests\Services\ErasureService;
use Asignua\FilamentGdprRequests\Services\RequestService;
use Asignua\FilamentGdprRequests\Tests\TestCase;
use Workbench\App\Models\Patron;
use Workbench\App\Models\PatronNote;
use Workbench\App\Models\User;

/**
 * Subjects and staff keyed by UUIDs. The whole suite also runs with UUID user keys
 * (FILAMENT_GDPR_REQUESTS_TEST_USER_KEY=uuid); here a UUID-keyed subject is used in both runs.
 */
class UuidKeysTest extends TestCase
{
    private function map(): void
    {
        app(PersonalDataRegistry::class)->flush();
        PersonalData::for(Patron::class)->subject(email: 'email')->export(['id', 'name', 'email'])
            ->erase(Erase::anonymize(['name' => Rule::fixed('Erased'), 'email' => Rule::null()]));
        PersonalData::for(PatronNote::class)->label('Notes')->of(Patron::class)->matchedBy('patron_id')->export(['id', 'body'])->erase(Erase::delete());
    }

    private function request(Patron $patron, User $dpo, ?string $key = null): GdprRequest
    {
        $request = GdprRequests::submit(RequestType::Erasure, $patron->email, $patron->name, 'please');
        app(RequestService::class)->linkSubject($request, Patron::class, $key ?? $patron->id, $dpo);
        app(RequestService::class)->verifyIdentity($request, $dpo, 'Checked.');

        return $request->refresh();
    }

    public function test_a_uuid_subject_is_linked_by_its_stored_spelling(): void
    {
        $this->map();
        $ada = Patron::query()->create(['name' => 'Ada', 'email' => 'ada@patron.example']);

        $request = $this->request($ada, $this->user('dpo'), strtoupper($ada->id));

        $this->assertSame(Patron::class, $request->subject_model);
        $this->assertSame($ada->id, $request->subject_id);
    }

    public function test_a_key_that_is_no_uuid_finds_no_subject(): void
    {
        $this->map();
        $dpo = $this->user('dpo');
        $request = GdprRequests::submit(RequestType::Erasure, null, 'Ada', 'please');

        $this->expectException(GdprException::class);

        app(RequestService::class)->linkSubject($request, Patron::class, '42', $dpo);
    }

    public function test_a_uuid_subject_can_be_given_when_the_request_is_submitted(): void
    {
        $this->map();
        $ada = Patron::query()->create(['name' => 'Ada', 'email' => 'ada@patron.example']);

        $request = GdprRequests::submit(RequestType::Access, null, 'Ada', 'please', subjectModel: Patron::class, subjectId: $ada->id);

        $this->assertSame($ada->id, $request->refresh()->subject_id);
    }

    public function test_a_uuid_subject_is_erased_and_nobody_else(): void
    {
        $this->map();
        $ada = Patron::query()->create(['name' => 'Ada', 'email' => 'ada@patron.example']);
        $bruno = Patron::query()->create(['name' => 'Bruno', 'email' => 'bruno@patron.example']);
        PatronNote::query()->create(['patron_id' => $ada->id, 'body' => 'Ada 1']);
        PatronNote::query()->create(['patron_id' => $ada->id, 'body' => 'Ada 2']);
        PatronNote::query()->create(['patron_id' => $bruno->id, 'body' => 'Bruno 1']);
        $request = $this->request($ada, $this->user('dpo', 'Confirmer'));

        $plan = app(ErasureService::class)->plan($request);
        $this->assertFalse($plan->isBlocked(), implode('; ', array_map(fn ($b) => $b->message(), $plan->allBlockers())));
        $this->assertSame(2, $plan->group(PatronNote::class)->matched);

        app(ErasureService::class)->confirm($request, $this->user('dpo', 'Confirmer'));
        app(ErasureService::class)->start($request->refresh(), $this->user('dpo', 'Runner'));

        $this->assertSame(RequestStatus::Fulfilled, $request->refresh()->status);
        $this->assertSame('Erased', $ada->refresh()->name);
        $this->assertSame(0, PatronNote::query()->where('patron_id', $ada->id)->count());
        $this->assertSame('Bruno', $bruno->refresh()->name);
        $this->assertSame(1, PatronNote::query()->where('patron_id', $bruno->id)->count());
    }

    public function test_staff_keys_are_stored_as_text_of_the_user_key(): void
    {
        $this->map();
        $dpo = $this->user('dpo');
        $assignee = $this->user('manager');
        $request = $this->request(Patron::query()->create(['name' => 'Ada', 'email' => 'ada@patron.example']), $dpo);

        app(RequestService::class)->assign($request, $assignee->getKey(), $dpo);
        $request->refresh();

        $this->assertSame((string) $assignee->getKey(), $request->assignee_id);
        $this->assertSame((string) $dpo->getKey(), $request->identity_verified_by);
        $this->assertSame((string) $dpo->getKey(), $request->events()->where('event', 'assigned')->sole()->actor_id);
        $this->assertSame(User::usesUuidKeys(), !ctype_digit((string) $assignee->getKey()));
    }
}
