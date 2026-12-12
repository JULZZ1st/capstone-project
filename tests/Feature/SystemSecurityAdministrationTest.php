<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\SecurityActivityEvent;
use App\Models\SecurityPermission;
use App\Models\User;
use Database\Seeders\SystemSecuritySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SystemSecurityAdministrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_system_security_administration_page(): void
    {
        $admin = $this->userWithRole('admin');
        $this->seed(SystemSecuritySeeder::class);

        $response = $this->actingAs($admin)->get(route('system-security.index'));

        $response->assertOk();
        $response->assertSee('Staff Account Management');
        $response->assertSee('Create Staff Account');
        $response->assertSee('Security Activity Trail');
        $response->assertSee('Admin and staff accounts', false);
        $response->assertSee('staff-admin-toolbar', false);
        $response->assertSee('staff-admin-filters', false);
        $response->assertSee('staff-column--center', false);
        $response->assertSee('security-filter-bar', false);
        $response->assertSee('security-search-field', false);
        $response->assertDontSee('>Search</button>', false);
        $filterDropdown = file_get_contents(resource_path('views/components/system-security/filter-dropdown.blade.php'));
        $this->assertStringContainsString('x-form.custom-select', $filterDropdown);
        $this->assertStringContainsString('name="action"', $filterDropdown);
        $this->assertStringContainsString('data-security-action-filter', $filterDropdown);
        $response->assertDontSee('<option value="admin">Administrator</option>', false);
        $response->assertSee('value="staff"', false);
        $response->assertDontSee('TOTP');
        $response->assertDontSee('Simulated Key');
        $response->assertDontSee('Task permissions');
        $this->assertDatabaseHas('security_permissions', ['name' => SecurityPermission::query()->firstOrFail()->name]);
    }

    public function test_sidebar_selection_tracks_the_current_route_after_returning_to_system_administration(): void
    {
        $admin = $this->userWithRole('admin');
        $this->seed(SystemSecuritySeeder::class);

        $securityPage = $this->actingAs($admin)->get(route('system-security.index'))->assertOk();
        $this->assertSame(['System Administration'], $this->activeSidebarLabels($securityPage->getContent()));

        $dashboardPage = $this->get(route('dashboard'))->assertOk();
        $this->assertSame(['Dashboard'], $this->activeSidebarLabels($dashboardPage->getContent()));

        $returnedSecurityPage = $this->get(route('system-security.index'))->assertOk();
        $this->assertSame(['System Administration'], $this->activeSidebarLabels($returnedSecurityPage->getContent()));
    }

    public function test_staff_cannot_view_system_security_administration_page(): void
    {
        $staff = $this->userWithRole('staff');
        $this->seed(SystemSecuritySeeder::class);

        $response = $this->actingAs($staff)->get(route('system-security.index'));

        $response->assertForbidden();
    }

    public function test_admin_can_filter_security_activity_events(): void
    {
        $admin = $this->userWithRole('admin');
        $this->seed(SystemSecuritySeeder::class);

        SecurityActivityEvent::query()->create([
            'user_id' => $admin->id,
            'actor_id' => $admin->id,
            'action' => 'permission_reviewed',
            'summary' => 'Reviewed administrative security permissions.',
            'ip_address' => '10.0.0.15',
            'occurred_at' => now(),
        ]);

        $response = $this->actingAs($admin)->get(route('system-security.index', [
            'action' => 'permission_reviewed',
            'search' => 'permissions',
        ]));

        $response->assertOk();
        $response->assertSee('Reviewed administrative security permissions.');
    }

    public function test_admin_can_filter_security_activity_events_by_date_range(): void
    {
        $admin = $this->userWithRole('admin');
        $this->seed(SystemSecuritySeeder::class);
        SecurityActivityEvent::query()->create([
            'user_id' => $admin->id,
            'actor_id' => $admin->id,
            'action' => 'date_range_inside',
            'summary' => 'Activity inside selected date range.',
            'ip_address' => '10.0.0.15',
            'occurred_at' => '2026-01-15 12:00:00',
        ]);
        SecurityActivityEvent::query()->create([
            'user_id' => $admin->id,
            'actor_id' => $admin->id,
            'action' => 'date_range_outside',
            'summary' => 'Activity outside selected date range.',
            'ip_address' => '10.0.0.15',
            'occurred_at' => '2026-02-15 12:00:00',
        ]);

        $response = $this->actingAs($admin)->get(route('system-security.index', [
            'date_from' => '2026-01-01',
            'date_to' => '2026-01-31',
        ]));

        $response->assertOk()
            ->assertSee('Activity inside selected date range.')
            ->assertDontSee('Activity outside selected date range.')
            ->assertSee('name="date_from" value="2026-01-01"', false)
            ->assertSee('name="date_to" value="2026-01-31"', false);
    }

    public function test_ajax_activity_filter_returns_only_the_results_partial(): void
    {
        $admin = $this->userWithRole('admin');
        $this->seed(SystemSecuritySeeder::class);
        $summary = 'AJAX activity record without a full layout.';
        $this->createActivityEvent($admin, 'donor_deleted', $summary);

        $response = $this->actingAs($admin)->get(
            route('system-security.index', ['action' => 'donor_deleted']),
            ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'],
        );

        $response->assertOk()->assertJsonStructure(['html']);
        $this->assertStringContainsString($summary, $response->json('html'));
        $this->assertStringNotContainsString('<html', $response->json('html'));
        $this->assertStringNotContainsString('Staff Account Management', $response->json('html'));
    }

    public function test_ajax_activity_filter_preserves_action_validation_errors_as_json(): void
    {
        $admin = $this->userWithRole('admin');
        $this->seed(SystemSecuritySeeder::class);

        $this->actingAs($admin)->get(
            route('system-security.index', ['action' => 'not_an_existing_activity_action']),
            ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'],
        )->assertUnprocessable()
            ->assertJsonValidationErrors('action');
    }

    public function test_each_activity_action_filter_returns_only_its_matching_events_and_stays_selected(): void
    {
        $admin = $this->userWithRole('admin');
        $this->seed(SystemSecuritySeeder::class);
        $events = [
            'admin_authenticated' => 'Test activity: admin authenticated.',
            'disbursement_requested' => 'Test activity: disbursement requested.',
            'donor_deleted' => 'Test activity: donor deleted.',
            'staff_account_created' => 'Test activity: staff account created.',
            'staff_account_deactivated' => 'Test activity: staff account deactivated.',
            'staff_temporary_password_reset' => 'Test activity: staff temporary password reset.',
            'system_action_failed' => 'Test activity: system action failed.',
            'system_action_succeeded' => 'Test activity: system action succeeded.',
            'bank_statement_imported' => 'Test activity: bank statement imported.',
            'workspace_created' => 'Test activity: workspace created.',
        ];

        foreach ($events as $action => $summary) {
            $this->createActivityEvent($admin, $action, $summary);
        }
        $unrelatedSummary = 'Test activity: unrelated action.';
        $this->createActivityEvent($admin, 'permission_reviewed', $unrelatedSummary);

        foreach ($events as $action => $summary) {
            $response = $this->actingAs($admin)
                ->get(route('system-security.index', ['action' => $action]))
                ->assertOk()
                ->assertSee($summary)
                ->assertDontSee($unrelatedSummary);

            foreach ($events as $otherAction => $otherSummary) {
                if ($otherAction !== $action) {
                    $response->assertDontSee($otherSummary);
                }
            }

            $xpath = $this->xpath($response->getContent());
            $this->assertSame($action, $xpath->evaluate('string(//select[@name="action"]/option[@selected]/@value)'));
            $this->assertSame(
                ucwords(str_replace('_', ' ', $action)),
                $xpath->evaluate('string(//*[@id="security-action-filter-trigger"]//*[@data-custom-select-value])'),
            );

            $ajaxHtml = $this->get(
                route('system-security.index', ['action' => $action]),
                ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'],
            )->assertOk()->assertJsonStructure(['html'])->json('html');
            $this->assertStringContainsString($summary, $ajaxHtml);
            $this->assertStringNotContainsString($unrelatedSummary, $ajaxHtml);

            foreach ($events as $otherAction => $otherSummary) {
                if ($otherAction !== $action) {
                    $this->assertStringNotContainsString($otherSummary, $ajaxHtml);
                }
            }
        }
    }

    public function test_activity_search_and_action_filter_work_together_and_all_actions_can_be_restored(): void
    {
        $admin = $this->userWithRole('admin');
        $this->seed(SystemSecuritySeeder::class);
        $matchingSummary = 'Asteria fund request submitted successfully.';
        $sameActionSummary = 'Second staff account record.';
        $otherActionSummary = 'Asteria donor profile deleted.';
        $this->createActivityEvent($admin, 'disbursement_requested', $matchingSummary);
        $this->createActivityEvent($admin, 'staff_account_created', $sameActionSummary);
        $this->createActivityEvent($admin, 'donor_deleted', $otherActionSummary);

        $combined = $this->actingAs($admin)->get(route('system-security.index', [
            'action' => 'disbursement_requested',
            'search' => 'Asteria',
        ]))->assertOk()
            ->assertSee($matchingSummary)
            ->assertDontSee($sameActionSummary)
            ->assertDontSee($otherActionSummary);

        $ajaxCombined = $this->get(
            route('system-security.index', [
                'action' => 'disbursement_requested',
                'search' => 'Asteria',
            ]),
            ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'],
        )->assertOk()->assertJsonStructure(['html'])->json('html');
        $this->assertStringContainsString($matchingSummary, $ajaxCombined);
        $this->assertStringNotContainsString($sameActionSummary, $ajaxCombined);
        $this->assertStringNotContainsString($otherActionSummary, $ajaxCombined);

        $xpath = $this->xpath($combined->getContent());
        $this->assertSame('disbursement_requested', $xpath->evaluate('string(//select[@name="action"]/option[@selected]/@value)'));
        $this->assertSame('Asteria', $xpath->evaluate('string(//input[@name="search"]/@value)'));
        $this->assertSame(
            'Disbursement Requested',
            $xpath->evaluate('string(//*[@id="security-action-filter-trigger"]//*[@data-custom-select-value])'),
        );
        $this->assertSame(1, $xpath->query('//button[@data-activity-clear][not(@hidden)]')->length);

        $searchOnly = $this->get(route('system-security.index', ['search' => 'Asteria']))
            ->assertOk()
            ->assertSee($matchingSummary)
            ->assertSee($otherActionSummary)
            ->assertDontSee($sameActionSummary);

        $allActions = $this->get(route('system-security.index'))
            ->assertOk()
            ->assertSee($matchingSummary)
            ->assertSee($sameActionSummary)
            ->assertSee($otherActionSummary);
        $allActionsXpath = $this->xpath($allActions->getContent());
        $this->assertSame('', $allActionsXpath->evaluate('string(//select[@name="action"]/option[@selected]/@value)'));
        $this->assertSame(0, $allActionsXpath->query('//button[@data-activity-clear][not(@hidden)]')->length);
        $this->assertSame(1, $this->xpath($searchOnly->getContent())->query('//button[@data-activity-clear][not(@hidden)]')->length);

        $this->get(route('system-security.index', ['search' => 'no matching activity']))
            ->assertOk()
            ->assertSee('No security activity logs match the current filters.');
    }

    public function test_activity_pagination_preserves_action_and_search_filters(): void
    {
        $admin = $this->userWithRole('admin');
        $this->seed(SystemSecuritySeeder::class);
        config(['system_security.pagination.activity_events' => 1]);
        $firstSummary = 'Pagination marker first record.';
        $secondSummary = 'Pagination marker second record.';
        $this->createActivityEvent($admin, 'staff_account_created', $firstSummary);
        $this->createActivityEvent($admin, 'staff_account_created', $secondSummary);

        $pageOne = $this->actingAs($admin)->get(route('system-security.index', [
            'action' => 'staff_account_created',
            'search' => 'Pagination marker',
        ]))->assertOk()
            ->assertSee($firstSummary)
            ->assertDontSee($secondSummary);

        $xpath = $this->xpath($pageOne->getContent());
        $pageTwoLink = html_entity_decode($xpath->evaluate('string(//a[@aria-label="Go to page 2"]/@href)'));
        $this->assertStringContainsString('action=staff_account_created', $pageTwoLink);
        $this->assertStringContainsString('search=Pagination', $pageTwoLink);

        $this->get(route('system-security.index', [
            'action' => 'staff_account_created',
            'search' => 'Pagination marker',
            'page' => 2,
        ]))->assertOk()
            ->assertSee($secondSummary)
            ->assertDontSee($firstSummary);

        $ajaxPageTwo = $this->get(
            route('system-security.index', [
                'action' => 'staff_account_created',
                'search' => 'Pagination marker',
                'page' => 2,
            ]),
            ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'],
        )->assertOk()->assertJsonStructure(['html'])->json('html');
        $this->assertStringContainsString($secondSummary, $ajaxPageTwo);
        $this->assertStringNotContainsString($firstSummary, $ajaxPageTwo);
    }

    public function test_account_action_panels_use_shared_single_open_behavior(): void
    {
        $admin = $this->userWithRole('admin');
        $this->seed(SystemSecuritySeeder::class);

        $content = $this->actingAs($admin)
            ->get(route('system-security.index'))
            ->assertOk()
            ->getContent();

        $this->assertSame(1, substr_count($content, 'data-account-actions'));
        $accountActions = file_get_contents(resource_path('js/staff-account-actions.js'));
        $this->assertStringContainsString("menu.querySelector(':scope > div')", $accountActions);
    }

    public function test_unused_two_factor_controls_are_disabled_without_dropping_legacy_storage(): void
    {
        $admin = $this->userWithRole('admin');
        $this->seed(SystemSecuritySeeder::class);

        $this->assertFalse(\Illuminate\Support\Facades\Route::has('system-security.two-factor-enforcement.update'));
        $this->assertDatabaseCount('user_security_profiles', 0);
        $this->actingAs($admin)->get(route('system-security.index'))
            ->assertOk()
            ->assertDontSee('two-factor-enforcement')
            ->assertDontSee('2FA Authorization');
    }

    private function userWithRole(string $role): User
    {
        $roleModel = Role::query()->firstOrCreate(
            ['name' => $role],
            [
                'display_name' => ucfirst($role),
                'description' => ucfirst($role).' role',
            ],
        );

        return User::factory()->create(['role_id' => $roleModel->id]);
    }

    private function createActivityEvent(User $admin, string $action, string $summary): SecurityActivityEvent
    {
        return SecurityActivityEvent::query()->create([
            'user_id' => $admin->id,
            'actor_id' => $admin->id,
            'action' => $action,
            'summary' => $summary,
            'ip_address' => '10.0.0.15',
            'occurred_at' => now(),
        ]);
    }

    private function xpath(string $html): \DOMXPath
    {
        $dom = new \DOMDocument();
        $dom->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return new \DOMXPath($dom);
    }

    private function activeSidebarLabels(string $html): array
    {
        $dom = new \DOMDocument();
        $dom->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);
        $labels = [];

        foreach ($xpath->query('//aside[@id="app-sidebar"]//a[@aria-current="page"]') as $link) {
            $labels[] = trim($link->textContent);
        }

        return $labels;
    }
}
