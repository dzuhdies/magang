<?php

namespace Tests\Unit;

use App\Models\InternshipApplication;
use App\Models\Logbook;
use App\Models\StudentProfile;
use Carbon\Carbon;
use Tests\TestCase;

class DomainRulesTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_logbook_is_editable_on_the_day_itself_and_the_next_day(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 6, 15, 9, 0, 0, 'Asia/Jakarta'));

        $this->assertTrue(Logbook::isDateEditable('2026-06-15'));
        $this->assertTrue(Logbook::isDateEditable('2026-06-14'));
    }

    public function test_logbook_is_locked_from_two_days_after_and_for_future_dates(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 6, 15, 9, 0, 0, 'Asia/Jakarta'));

        $this->assertFalse(Logbook::isDateEditable('2026-06-13'));
        $this->assertFalse(Logbook::isDateEditable('2026-06-16'));
    }

    public function test_logbook_editable_range_is_yesterday_and_today(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 6, 15, 9, 0, 0, 'Asia/Jakarta'));

        [$start, $end] = Logbook::editableRange();

        $this->assertSame('2026-06-14', $start->toDateString());
        $this->assertSame('2026-06-15', $end->toDateString());
    }

    public function test_logbook_editability_boundary_is_deterministic_at_midnight(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 6, 15, 23, 59, 59, 'Asia/Jakarta'));
        $this->assertTrue(Logbook::isDateEditable('2026-06-14'));

        Carbon::setTestNow(Carbon::create(2026, 6, 16, 0, 0, 0, 'Asia/Jakarta'));
        $this->assertFalse(Logbook::isDateEditable('2026-06-14'));
        $this->assertTrue(Logbook::isDateEditable('2026-06-15'));
    }

    public function test_student_wfh_period_is_inclusive_of_both_boundaries(): void
    {
        $profile = new StudentProfile([
            'wfh_start_date' => '2026-06-10',
            'wfh_end_date' => '2026-06-12',
        ]);

        $this->assertFalse($profile->isWfhOn('2026-06-09'));
        $this->assertTrue($profile->isWfhOn('2026-06-10'));
        $this->assertTrue($profile->isWfhOn('2026-06-11'));
        $this->assertTrue($profile->isWfhOn('2026-06-12'));
        $this->assertFalse($profile->isWfhOn('2026-06-13'));
    }

    public function test_student_without_wfh_dates_is_never_on_wfh(): void
    {
        $profile = new StudentProfile;

        $this->assertFalse($profile->isWfhOn('2026-06-10'));
    }

    public function test_internship_duration_counts_both_start_and_end_dates(): void
    {
        $application = new InternshipApplication([
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-30',
        ]);

        $this->assertSame(30, $application->duration_days);
    }

    public function test_approval_logbook_cannot_be_edited_by_the_student(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 6, 15, 9, 0, 0, 'Asia/Jakarta'));
        $logbook = new Logbook(['date' => '2026-06-15', 'status' => Logbook::STATUS_APPROVED]);

        $this->assertFalse($logbook->isEditableByStudent($logbook->date->copy()));
    }
}
