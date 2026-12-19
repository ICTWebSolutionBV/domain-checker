<?php

namespace Tests\Feature;

use App\Mail\MailMonitorDigest;
use App\Models\MailMonitor;
use App\Models\MailScan;
use App\Models\Setting;
use App\Models\User;
use App\Services\MailCheck\Dns\Resolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\Support\FakeResolver;
use Tests\TestCase;

class MailMonitorTest extends TestCase
{
    use RefreshDatabase;

    private FakeResolver $dns;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dns = new FakeResolver;
        foreach (['voorbeeld.nl', 'tweede.nl', 'derde.nl'] as $domain) {
            // M365 with SPF -all and DMARC p=none: one major warning, dmarc_policy_none.
            $this->dns->add($domain, 'MX', '0 mail.protection.outlook.com')
                ->txt($domain, 'v=spf1 include:spf.protection.outlook.com -all')
                ->txt("_dmarc.$domain", "v=DMARC1; p=none; rua=mailto:dmarc@$domain");
        }
        $this->dns->add('mail.protection.outlook.com', 'A', '198.51.100.14')->txt('spf.protection.outlook.com', 'v=spf1 ip4:40.92.0.0/15 -all');
        $this->app->instance(Resolver::class, $this->dns);
        Http::fake(['*' => Http::response('', 404)]);
        Mail::fake();
    }

    public function test_the_first_run_stores_team_scans_and_is_a_silent_baseline(): void
    {
        $user = User::factory()->create();
        MailMonitor::create(['domain' => 'voorbeeld.nl', 'user_id' => $user->id]);
        MailMonitor::create(['domain' => 'tweede.nl', 'user_id' => $user->id]);

        $this->artisan('mail-check:monitor')->assertSuccessful();

        foreach (MailMonitor::all() as $monitor) {
            $scan = MailScan::where('domain', $monitor->domain)->sole();
            $this->assertSame([$scan->id, null, null, 'en'], [$monitor->last_scan_id, $scan->visitor_hash, $scan->user_id, $scan->lang]);
            $this->assertNotNull($monitor->last_checked_at);
            $this->assertContains('dmarc|dmarc_policy_none', $monitor->issues);
            $this->assertSame($monitor->issues, $monitor->alerted);
        }
        Mail::assertNothingQueued();
    }

    public function test_a_new_issue_queues_one_digest_to_the_setting_address_and_only_once(): void
    {
        Setting::set('mail_monitor_email', 'alerts@example.com');
        MailMonitor::create(['domain' => 'voorbeeld.nl', 'user_id' => User::factory()->create()->id]);
        $this->artisan('mail-check:monitor')->assertSuccessful();

        // A second MX host that does not resolve: a new warning (MX carries no score weight).
        $this->dns->add('voorbeeld.nl', 'MX', '10 kapot.voorbeeld.nl');
        $this->artisan('mail-check:monitor')->assertSuccessful();
        $this->artisan('mail-check:monitor')->assertSuccessful();

        Mail::assertQueuedCount(1);
        Mail::assertQueued(MailMonitorDigest::class, function (MailMonitorDigest $mail) {
            $domain = $mail->domains[0];
            $html = $mail->render();

            return $mail->hasTo('alerts@example.com') && count($mail->domains) === 1 && $domain['domain'] === 'voorbeeld.nl'
                && $domain['issues'] === [['severity' => 'warning', 'title' => '1 of the 2 mail servers are unreachable']]
                && [$domain['score_before'], $domain['score']] === [5.8, 5.8]
                && str_contains($html, e(rtrim(config('app.url'), '/').'/mail?domain=voorbeeld.nl'))
                && str_contains($html, '1 of the 2 mail servers are unreachable');
        });
        // The unchanged third night only updated the latest row.
        $this->assertSame(2, MailScan::where('domain', 'voorbeeld.nl')->count());
        $this->assertSame(MailScan::latest('id')->value('id'), MailMonitor::sole()->last_scan_id);
    }

    public function test_without_a_setting_each_domain_goes_to_whoever_added_it(): void
    {
        $log = Log::spy();
        [$anna, $bram] = User::factory()->count(2)->create();
        // Checked before with no issues, so this run's DMARC warning is new.
        $seen = ['last_checked_at' => now()->subDay(), 'issues' => [], 'alerted' => []];
        MailMonitor::create(['domain' => 'voorbeeld.nl', 'user_id' => $anna->id] + $seen);
        MailMonitor::create(['domain' => 'tweede.nl', 'user_id' => $bram->id] + $seen);
        MailMonitor::create(['domain' => 'derde.nl'] + $seen);

        $this->artisan('mail-check:monitor')->assertSuccessful();

        Mail::assertQueuedCount(2);
        Mail::assertQueued(MailMonitorDigest::class, fn ($mail) => $mail->hasTo($anna->email) && array_column($mail->domains, 'domain') === ['voorbeeld.nl']);
        Mail::assertQueued(MailMonitorDigest::class, fn ($mail) => $mail->hasTo($bram->email) && array_column($mail->domains, 'domain') === ['tweede.nl']);
        $log->shouldHaveReceived('warning')->once()->withArgs(fn ($message, $context) => $context === ['domains' => ['derde.nl']]);
    }

    public function test_a_failing_domain_is_logged_and_does_not_stop_the_run(): void
    {
        $log = Log::spy();
        $fake = $this->dns;
        $this->mock(Resolver::class, function ($mock) use ($fake) {
            $mock->shouldReceive('resolve')->andReturnUsing(fn ($name, $type) => $fake->resolve($name, $type));
            $mock->shouldReceive('resolveMany')->andReturnUsing(fn ($queries) => $queries[0][0] === 'aaa.nl' ? throw new RuntimeException('boom') : $fake->resolveMany($queries));
        });
        MailMonitor::create(['domain' => 'aaa.nl']);
        MailMonitor::create(['domain' => 'voorbeeld.nl']);

        $this->artisan('mail-check:monitor')->assertSuccessful();

        $this->assertNull(MailMonitor::firstWhere('domain', 'aaa.nl')->last_checked_at);
        $this->assertNotNull(MailMonitor::firstWhere('domain', 'voorbeeld.nl')->last_checked_at);
        $log->shouldHaveReceived('error')->once()->withArgs(fn ($message, $context) => $context['domain'] === 'aaa.nl');
    }

    public function test_the_domain_option_scans_only_that_monitor(): void
    {
        MailMonitor::create(['domain' => 'voorbeeld.nl']);
        MailMonitor::create(['domain' => 'tweede.nl']);

        $this->artisan('mail-check:monitor', ['--domain' => 'https://www.Tweede.nl/'])->assertSuccessful();

        $this->assertSame(['tweede.nl'], MailScan::pluck('domain')->all());
    }

    public function test_guests_are_sent_to_the_login(): void
    {
        $monitor = MailMonitor::create(['domain' => 'voorbeeld.nl']);

        $this->get('/mail/monitoring')->assertRedirect('/login');
        $this->post('/mail/monitoring', ['domains' => 'tweede.nl'])->assertRedirect('/login');
        $this->delete("/mail/monitoring/{$monitor->id}")->assertRedirect('/login');
        $this->post("/mail/monitoring/{$monitor->id}/scan")->assertRedirect('/login');
        $this->put('/settings/monitoring', ['email' => 'x@example.com'])->assertRedirect('/login');
        $this->assertSame(1, MailMonitor::count());
    }

    public function test_the_page_lists_the_monitors_by_domain(): void
    {
        $user = User::factory()->create(['name' => 'Anna']);
        $scan = MailScan::create(['domain' => 'voorbeeld.nl', 'lang' => 'en', 'scanned_at' => now(), 'score' => 7.5, 'verdict' => 'attention',
            'statuses' => ['dmarc' => 'warning'], 'fingerprint' => 'x', 'result' => []]);
        MailMonitor::create(['domain' => 'voorbeeld.nl', 'user_id' => $user->id, 'last_scan_id' => $scan->id, 'last_checked_at' => now(), 'issues' => ['a', 'b']]);
        MailMonitor::create(['domain' => 'aaa.nl']);
        Setting::set('mail_monitor_email', 'alerts@example.com');

        $this->actingAs($user)->get('/mail/monitoring?lang=nl')->assertOk()->assertInertia(fn ($page) => $page
            ->component('MailCheck/Monitoring', false)
            ->where('lang', 'nl')
            ->where('alert_to', 'alerts@example.com')
            ->where('monitors.0.domain', 'aaa.nl')
            ->where('monitors.0.last_checked_at', null)
            ->where('monitors.0.score', null)
            ->where('monitors.0.open_issues', null)
            ->where('monitors.0.added_by', null)
            ->where('monitors.1.added_by', 'Anna')
            ->where('monitors.1.score', 7.5)
            ->where('monitors.1.verdict', 'attention')
            ->where('monitors.1.statuses', ['dmarc' => 'warning'])
            ->where('monitors.1.open_issues', 2)
            ->has('monitors.1', 9));
        $this->get('/mail/monitoring')->assertInertia(fn ($page) => $page->where('lang', 'en'));
    }

    public function test_adding_normalises_and_skips_invalid_input_and_duplicates(): void
    {
        $user = User::factory()->create();
        MailMonitor::create(['domain' => 'bestaand.nl']);

        $this->actingAs($user)->from('/mail/monitoring')
            ->post('/mail/monitoring', ['domains' => "Voorbeeld.NL, https://www.tweede.nl/pad\ngeen-domein\n\nvoorbeeld.nl bestaand.nl"])
            ->assertRedirect('/mail/monitoring')
            ->assertSessionHas('added', 2)
            ->assertSessionHas('skipped', ['geen-domein', 'voorbeeld.nl', 'bestaand.nl']);

        $this->assertSame(['bestaand.nl', 'tweede.nl', 'voorbeeld.nl'], MailMonitor::orderBy('domain')->pluck('domain')->all());
        $this->assertSame($user->id, MailMonitor::firstWhere('domain', 'tweede.nl')->user_id);
        $this->get('/mail/monitoring')->assertInertia(fn ($page) => $page->where('flash.added', 2)->where('flash.skipped', ['geen-domein', 'voorbeeld.nl', 'bestaand.nl']));
    }

    public function test_adding_is_capped_per_request_and_in_total(): void
    {
        $this->actingAs(User::factory()->create());

        $many = implode("\n", array_map(fn ($i) => "domein$i.nl", range(1, 101)));
        $this->post('/mail/monitoring', ['domains' => $many])->assertSessionHasErrors('domains');
        $this->assertSame(0, MailMonitor::count());

        MailMonitor::insert(array_map(fn ($i) => ['domain' => "vol$i.nl", 'issues' => '[]', 'alerted' => '[]'], range(1, 499)));
        $this->post('/mail/monitoring', ['domains' => 'een.nl twee.nl'])->assertSessionHasErrors('domains');
        $this->post('/mail/monitoring', ['domains' => 'een.nl vol1.nl'])->assertSessionHasNoErrors()->assertSessionHas('added', 1);
        $this->assertSame(500, MailMonitor::count());
    }

    public function test_scan_now_runs_the_nightly_scan_for_that_domain_only(): void
    {
        $monitor = MailMonitor::create(['domain' => 'voorbeeld.nl']);
        MailMonitor::create(['domain' => 'tweede.nl']);

        $this->actingAs(User::factory()->create())->from('/mail/monitoring')
            ->post(route('mail-monitoring.scan', $monitor))->assertRedirect('/mail/monitoring');

        $this->assertSame(['voorbeeld.nl'], MailScan::pluck('domain')->all());
        $this->assertNotNull($monitor->fresh()->last_checked_at);
    }

    public function test_removing_a_monitor_keeps_its_scans(): void
    {
        $scan = MailScan::create(['domain' => 'voorbeeld.nl', 'lang' => 'en', 'scanned_at' => now(), 'statuses' => [], 'fingerprint' => 'x', 'result' => []]);
        $monitor = MailMonitor::create(['domain' => 'voorbeeld.nl', 'last_scan_id' => $scan->id]);

        $this->actingAs(User::factory()->create())->from('/mail/monitoring')
            ->delete(route('mail-monitoring.destroy', $monitor))->assertRedirect('/mail/monitoring');

        $this->assertSame([0, 1], [MailMonitor::count(), MailScan::count()]);
    }

    public function test_the_alert_address_is_an_admin_setting(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'user']))
            ->put(route('settings.monitoring'), ['email' => 'alerts@example.com'])->assertForbidden();
        $this->assertNull(Setting::get('mail_monitor_email'));

        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->put(route('settings.monitoring'), ['email' => 'geen adres'])->assertSessionHasErrors('email');
        $this->put(route('settings.monitoring'), ['email' => 'alerts@example.com'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('alerts@example.com', Setting::get('mail_monitor_email'));
        $this->get('/settings')->assertInertia(fn ($page) => $page->where('monitorEmail', 'alerts@example.com'));

        $this->put(route('settings.monitoring'), ['email' => ''])->assertSessionHasNoErrors();
        $this->assertNull(Setting::get('mail_monitor_email'));
    }
}
