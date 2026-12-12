<?php

namespace Tests\Feature;

use App\Models\Donor;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Schoolees\Psgc\Models\City;
use Schoolees\Psgc\Models\Province;
use Schoolees\Psgc\Models\Region;
use Tests\TestCase;

class DonorInteractionRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_directory_creation_returns_to_the_donor_page_linked_from_the_portal(): void
    {
        $response = $this->actingAs($this->staff())->from(route('donors.index'))->post(route('donors.store'), [
            '_modal' => 'create',
            'donor_type' => 'individual', 'first_name' => 'Maria', 'last_name' => 'Santos',
            'contact_number' => '09170000123',
        ]);

        $response->assertRedirect(route('donors.index'));
        $this->get(route('donations.index'))->assertOk()
            ->assertSee(route('donors.index', ['from' => 'donations']), false);
        $this->get(route('donors.index', ['from' => 'donations']))->assertOk()
            ->assertSee('Back to Donations Portal');
        $this->assertDatabaseHas('donors', ['full_name' => 'Maria Santos']);
        $page = $this->get(route('donors.index'))->assertOk();
        $document = new \DOMDocument();
        $document->loadHTML($page->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $this->assertSame(1, $xpath->query('//dialog[@id="create-donor-modal"]')->length);
        $this->assertSame(0, $xpath->query('//dialog[@id="create-donor-modal"][@open]')->length);
        $page->assertSee('Maria Santos');
    }

    public function test_directory_validation_reopens_the_donor_form_with_submitted_values(): void
    {
        $this->actingAs($this->staff())->from(route('donors.index'))->post(route('donors.store'), [
            '_modal' => 'create',
            'donor_type' => 'individual', 'first_name' => 'Maria',
            'contact_number' => '09170000123',
        ])->assertRedirect(route('donors.index'))->assertSessionHasErrors('last_name');

        $page = $this->get(route('donors.index'))->assertOk();
        $document = new \DOMDocument();
        $document->loadHTML($page->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $this->assertSame(1, $xpath->query('//dialog[@id="create-donor-modal"][@open]')->length);
        $this->assertSame('Maria', $xpath->evaluate('string(//dialog[@id="create-donor-modal"]//input[@name="first_name"]/@value)'));
        $this->assertDatabaseCount('donors', 0);
    }

    public function test_duplicate_directory_creation_returns_to_the_same_form_for_review(): void
    {
        $donor = $this->donor();
        $this->actingAs($this->staff())->from(route('donors.index'))->post(route('donors.store'), [
            '_modal' => 'create',
            'donor_type' => 'individual', 'first_name' => $donor->first_name, 'last_name' => $donor->last_name,
            'contact_number' => $donor->contact_number,
        ])->assertRedirect(route('donors.index'))->assertSessionHas('duplicate_donor_detected', true);

        $this->assertDatabaseCount('donors', 1);
        $this->get(route('donors.index'))->assertOk()->assertSee('name="_confirm_duplicate" value="1"', false);
    }

    public function test_ajax_donor_removal_returns_success_instead_of_a_server_error(): void
    {
        $donor = $this->donor();

        $this->actingAs($this->staff())->deleteJson(route('donors.destroy', $donor))
            ->assertOk()
            ->assertJsonPath('id', $donor->id);
        $this->assertModelMissing($donor);
    }

    public function test_list_edit_forms_keep_middle_name_suffix_and_organization_tin(): void
    {
        $individual = $this->donor(['middle_name' => 'Reyes', 'suffix' => 'jr']);
        $organization = $this->donor([
            'donor_type' => 'organization', 'full_name' => 'Relief Foundation',
            'tin' => '123-456-789', 'contact_person' => 'Ana Cruz',
        ]);
        $xpath = $this->page('donors.index');

        $this->assertSame('Reyes', $this->field($xpath, $individual, 'middle_name')->getAttribute('value'));
        $this->assertSame('jr', $xpath->evaluate('string(//dialog[@id="edit-donor-modal-'.$individual->id.'"]//select[@name="suffix"]/option[@selected]/@value)'));
        $this->assertSame('123-456-789', $this->field($xpath, $organization, 'tin')->getAttribute('value'));
    }

    public function test_failed_edit_does_not_overwrite_other_donor_forms(): void
    {
        $edited = $this->donor(['first_name' => 'Ana', 'email' => 'ana@example.test']);
        $other = $this->donor(['first_name' => 'Maria', 'email' => 'maria@example.test']);
        $this->withSession(['_old_input' => [
            '_modal' => 'edit-'.$edited->id, 'donor_type' => 'individual',
            'first_name' => 'Submitted Name', 'email' => 'submitted@example.test',
        ]]);
        $xpath = $this->page('donors.index');

        $this->assertSame('Submitted Name', $this->field($xpath, $edited, 'first_name')->getAttribute('value'));
        $this->assertSame('Maria', $this->field($xpath, $other, 'first_name')->getAttribute('value'));
        $this->assertSame('maria@example.test', $this->field($xpath, $other, 'email')->getAttribute('value'));
        $this->assertSame('', $xpath->evaluate('string(//dialog[@id="create-donor-modal"]//input[@name="first_name"]/@value)'));
    }

    public function test_existing_unmatched_address_values_are_not_cleared_by_the_edit_form(): void
    {
        $donor = $this->donor([
            'region' => 'Legacy Region', 'province' => 'Legacy Province',
            'city_municipality' => 'Legacy City', 'barangay' => 'Legacy Barangay',
        ]);
        $xpath = $this->page('donors.index');

        foreach (['province' => 'Legacy Province', 'city_municipality' => 'Legacy City', 'barangay' => 'Legacy Barangay'] as $field => $value) {
            $query = '//dialog[@id="edit-donor-modal-'.$donor->id.'"]//select[@name="'.$field.'"]';
            $this->assertSame($value, $xpath->evaluate('string('.$query.'/option[@selected]/@value)'), $field);
            $this->assertSame(0, $xpath->query($query.'[@disabled]')->length, $field.' must be submitted');
        }
    }

    public function test_independent_cities_can_be_selected_without_a_province(): void
    {
        $region = Region::query()->create(['code' => '700000000', 'name' => 'Region VII (Central Visayas)']);
        Province::query()->create(['code' => '722000000', 'name' => 'Cebu', 'region_code' => $region->code]);
        City::query()->create(['code' => '730600000', 'name' => 'City of Cebu', 'region_code' => $region->code, 'province_code' => null]);
        City::query()->create(['code' => '723000000', 'name' => 'City of Toledo', 'region_code' => $region->code, 'province_code' => '722000000']);
        $xpath = $this->page('donors.index');

        $noneProvince = $xpath->query('//dialog[@id="create-donor-modal"]//select[@name="province"]/option[@data-none-province]')->item(0);
        $this->assertNotNull($noneProvince);
        $this->assertSame('__none_province__', $noneProvince->getAttribute('value'));
        $this->assertSame(1, $xpath->query('//dialog[@id="create-donor-modal"]//select[@name="province"]/option[@selected]')->length);
        $this->assertSame($region->code, $xpath->evaluate('string(//dialog[@id="create-donor-modal"]//input[@name="region"]/@data-code)'));
        $this->assertSame(1, $xpath->query('//dialog[@id="create-donor-modal"]//select[@name="city_municipality"]/option[@data-independent-city and @value="City of Cebu"]')->length);
        $cityOptions = [];
        foreach ($xpath->query('//dialog[@id="create-donor-modal"]//select[@name="city_municipality"]/option') as $option) {
            $cityOptions[] = $option->getAttribute('value');
        }
        $toledoIndex = array_search('City of Toledo', $cityOptions, true);
        $cebuIndex = array_search('City of Cebu', $cityOptions, true);
        $this->assertIsInt($toledoIndex);
        $this->assertIsInt($cebuIndex);
        $this->assertLessThan($cebuIndex, $toledoIndex);
        $this->getJson(route('locations.cities', ['region_code' => $region->code]))
            ->assertOk()->assertJsonFragment(['name' => 'City of Cebu']);
    }

    public function test_donor_wizard_final_submit_validates_hidden_steps(): void
    {
        $script = file_get_contents(resource_path('js/app.js'));

        $this->assertStringContainsString(
            'const invalidDonorWizardField = (step, includeHidden = false)',
            $script,
        );
        $this->assertStringContainsString(
            'steps.findIndex((step) => invalidDonorWizardField(step, true))',
            $script,
        );
    }

    public function test_donor_forms_have_unique_field_ids_on_directory_and_donation_entry_pages(): void
    {
        $this->donor();
        $this->donor();

        foreach (['donors.index', 'donations.create'] as $route) {
            $xpath = $this->page($route);
            $this->assertSame(0, $xpath->query('//*[starts-with(name(), "x-")]')->length, $route.' contains unrendered Blade components');
            $ids = [];
            foreach ($xpath->query('//input[@id] | //select[@id] | //textarea[@id]') as $field) {
                $id = $field->getAttribute('id');
                $this->assertArrayNotHasKey($id, $ids, $route.' has duplicate field id '.$id);
                $ids[$id] = true;
            }
        }
    }

    public function test_organization_profile_details_are_complete_in_both_directory_contexts(): void
    {
        $donor = $this->donor([
            'donor_type' => 'organization', 'full_name' => 'Community Relief Foundation',
            'contact_person' => 'Maria Santos', 'contact_number' => '09170000123',
            'email' => 'community.relief.foundation@example.test', 'preferred_contact_method' => 'email',
            'tin' => '123-456-789', 'address' => '123 Community Road',
            'barangay' => 'Test Barangay', 'city_municipality' => 'Test City',
            'province' => 'Test Province', 'region' => 'Test Region',
            'notes' => "Contact the coordinator.\nAvailable on weekdays.",
        ]);

        foreach ([[], ['from' => 'donations']] as $query) {
            $route = 'donors.index';
            $xpath = $this->page($route, $query);
            $dialog = '//dialog[@id="view-donor-modal-'.$donor->id.'"]';
            $this->assertSame(1, $xpath->query($dialog)->length);
            $this->assertSame($donor->full_name, $xpath->evaluate('string('.$dialog.'//h2)'));

            foreach ([
                'Contact Person' => $donor->contact_person,
                'Contact Number' => $donor->contact_number,
                'Email' => $donor->email,
                'Preferred Contact' => 'Email',
                'TIN' => $donor->tin,
                'Street / Purok / House No.' => $donor->address,
                'Barangay' => $donor->barangay,
                'City / Municipality' => $donor->city_municipality,
                'Province' => $donor->province,
                'Region' => $donor->region,
            ] as $label => $value) {
                $this->assertSame($value, $xpath->evaluate('string('.$dialog.'//dt[normalize-space()="'.$label.'"]/following-sibling::dd[1])'), $route.': '.$label);
            }

            $this->assertSame($donor->notes, $xpath->evaluate('string('.$dialog.'//section[@aria-labelledby="view-donor-modal-'.$donor->id.'-notes"]/p)'));
        }
    }

    private function page(string $route, array $query = []): \DOMXPath
    {
        $response = $this->actingAs($this->staff())->get(route($route, $query))->assertOk();
        $document = new \DOMDocument();
        $document->loadHTML('<?xml encoding="utf-8" ?>'.$response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);

        return new \DOMXPath($document);
    }

    private function field(\DOMXPath $xpath, Donor $donor, string $name): \DOMElement
    {
        $field = $xpath->query('//dialog[@id="edit-donor-modal-'.$donor->id.'"]//input[@name="'.$name.'"]')->item(0);
        $this->assertInstanceOf(\DOMElement::class, $field);

        return $field;
    }

    private function staff(): User
    {
        $role = Role::query()->firstOrCreate(['name' => Role::STAFF], config('auth_defaults.roles.staff'));

        return User::factory()->create(['role_id' => $role->id]);
    }

    private function donor(array $attributes = []): Donor
    {
        return Donor::query()->create(array_merge([
            'donor_type' => 'individual', 'first_name' => 'Juan', 'last_name' => 'Cruz',
            'full_name' => 'Juan Cruz', 'address' => 'Poblacion', 'contact_number' => '09171234567', 'status' => 'active',
        ], $attributes));
    }
}
