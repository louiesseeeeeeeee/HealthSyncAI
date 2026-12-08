<?php

use App\Livewire\MedicalSupplies;
use App\Livewire\Prescriptions;
use App\Models\MedicalSupply;
use App\Models\MedicalSupplyDispense;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\User;
use Livewire\Livewire;

it('restricts the inventory workspace to authenticated clinic staff and administrators', function () {
    $this->get(route('medical-supplies'))
        ->assertRedirect(route('login'));

    $disabledUser = User::factory()->create(['role' => User::ROLE_DISABLED]);

    $this->actingAs($disabledUser)
        ->get(route('medical-supplies'))
        ->assertForbidden();
});

it('records supply creation, restock, and usage while preventing stock from going negative', function () {
    $staff = User::factory()->create();
    $patient = Patient::factory()->create(['patient_number' => 'PAT-SUPPLY-001']);

    Livewire::actingAs($staff)->test(MedicalSupplies::class)
        ->set('name', 'Exam gloves')
        ->set('unit', 'box')
        ->set('reorderLevel', '3')
        ->call('saveSupply')
        ->assertHasNoErrors();

    $supply = MedicalSupply::query()->where('name', 'Exam gloves')->firstOrFail();
    expect($supply->quantity_on_hand)->toBe(0);

    Livewire::actingAs($staff)->test(MedicalSupplies::class)
        ->call('prepareRestock', $supply->id)
        ->set('restockQuantity', '10')
        ->set('restockNotes', 'Initial synthetic stock')
        ->call('restockSupply')
        ->assertHasNoErrors();

    expect($supply->fresh()->quantity_on_hand)->toBe(10);
    $this->assertDatabaseHas('medical_supply_transactions', [
        'medical_supply_id' => $supply->id,
        'recorded_by_user_id' => $staff->id,
        'movement_type' => 'restock',
        'quantity' => 10,
    ]);

    Livewire::actingAs($staff)->test(MedicalSupplies::class)
        ->call('prepareUsage', $supply->id)
        ->set('usageQuantity', '6')
        ->set('usagePatientNumber', $patient->patient_number)
        ->set('usageNotes', 'Synthetic usage')
        ->call('recordUsage')
        ->assertHasNoErrors();

    expect($supply->fresh()->quantity_on_hand)->toBe(4);
    $this->assertDatabaseHas('medical_supply_transactions', [
        'medical_supply_id' => $supply->id,
        'patient_id' => $patient->id,
        'recorded_by_user_id' => $staff->id,
        'movement_type' => 'usage',
        'quantity' => 6,
        'notes' => 'Synthetic usage',
    ]);

    Livewire::actingAs($staff)->test(MedicalSupplies::class)
        ->call('prepareUsage', $supply->id)
        ->set('usageQuantity', '5')
        ->call('recordUsage')
        ->assertHasErrors(['usageQuantity'])
        ->assertSee('There is not enough stock to record this usage.');

    expect($supply->fresh()->quantity_on_hand)->toBe(4);
    $this->assertDatabaseCount('medical_supply_transactions', 2);
});

it('does not allow stock usage from an inactive supply', function () {
    $staff = User::factory()->create();
    $supply = MedicalSupply::factory()->create([
        'quantity_on_hand' => 8,
        'is_active' => false,
    ]);

    Livewire::actingAs($staff)->test(MedicalSupplies::class)
        ->call('prepareUsage', $supply->id)
        ->set('usageQuantity', '2')
        ->call('recordUsage')
        ->assertHasErrors(['usageSupplyId'])
        ->assertSee('Activate this supply before recording usage.');

    expect($supply->fresh()->quantity_on_hand)->toBe(8);
    $this->assertDatabaseCount('medical_supply_transactions', 0);
});

it('allows clinic staff to reactivate an inactive supply and record its usage', function () {
    $staff = User::factory()->create();
    $supply = MedicalSupply::factory()->create([
        'quantity_on_hand' => 8,
        'is_active' => false,
    ]);

    Livewire::actingAs($staff)->test(MedicalSupplies::class)
        ->assertSee('Activate')
        ->call('toggleSupplyStatus', $supply->id)
        ->assertHasNoErrors()
        ->assertSee('Medical supply was activated.')
        ->call('prepareUsage', $supply->id)
        ->set('usageQuantity', '3')
        ->call('recordUsage')
        ->assertHasNoErrors();

    expect($supply->fresh()->is_active)->toBeTrue()
        ->and($supply->fresh()->quantity_on_hand)->toBe(5);
    $this->assertDatabaseHas('medical_supply_transactions', [
        'medical_supply_id' => $supply->id,
        'recorded_by_user_id' => $staff->id,
        'movement_type' => 'usage',
        'quantity' => 3,
    ]);
});

it('records actual quantities dispensed against a prescription exactly once', function () {
    $staff = User::factory()->create();
    $patient = Patient::factory()->create([
        'patient_number' => 'PAT-DISPENSE-001',
        'first_name' => 'Mara',
        'middle_name' => null,
        'last_name' => 'Santos',
    ]);
    $prescription = Prescription::factory()->create(['patient_id' => $patient->id]);
    $supply = MedicalSupply::factory()->create([
        'name' => 'Cotton',
        'unit' => 'roll',
        'quantity_on_hand' => 10,
    ]);

    Livewire::actingAs($staff)->test(Prescriptions::class)
        ->call('openSupplyDispense', $prescription->id)
        ->set('dispenseSupplyIds', [(string) $supply->id])
        ->set("dispenseQuantities.{$supply->id}", '3')
        ->call('dispenseSupplies')
        ->assertHasNoErrors()
        ->assertSee('Supply quantities were recorded');

    expect($supply->fresh()->quantity_on_hand)->toBe(7);
    $dispense = MedicalSupplyDispense::query()->firstOrFail();
    expect($dispense->patient_number)->toBe('PAT-DISPENSE-001')
        ->and($dispense->patient_name)->toBe('Mara Santos')
        ->and($dispense->dispensed_by_user_id)->toBe($staff->id);

    $this->assertDatabaseHas('medical_supply_transactions', [
        'medical_supply_id' => $supply->id,
        'dispense_id' => $dispense->id,
        'prescription_id' => $prescription->id,
        'recorded_by_user_id' => $staff->id,
        'movement_type' => 'dispense',
        'quantity' => 3,
    ]);

    Livewire::actingAs($staff)->test(Prescriptions::class)
        ->call('openSupplyDispense', $prescription->id)
        ->assertHasErrors('dispensingPrescriptionId')
        ->call('dispenseSupplies')
        ->assertHasErrors('dispensingPrescriptionId');

    expect($supply->fresh()->quantity_on_hand)->toBe(7);
    $this->assertDatabaseCount('medical_supply_dispenses', 1);
    $this->assertDatabaseCount('medical_supply_transactions', 1);
});

it('rolls back dispensing when inventory is insufficient', function () {
    $staff = User::factory()->create();
    $prescription = Prescription::factory()->create();
    $supply = MedicalSupply::factory()->create(['quantity_on_hand' => 2]);

    Livewire::actingAs($staff)->test(Prescriptions::class)
        ->call('openSupplyDispense', $prescription->id)
        ->set('dispenseSupplyIds', [(string) $supply->id])
        ->set("dispenseQuantities.{$supply->id}", '3')
        ->call('dispenseSupplies')
        ->assertHasErrors("dispenseQuantities.{$supply->id}")
        ->assertSee('Insufficient stock');

    expect($supply->fresh()->quantity_on_hand)->toBe(2);
    $this->assertDatabaseCount('medical_supply_dispenses', 0);
    $this->assertDatabaseCount('medical_supply_transactions', 0);
});

it('reverses a dispense without erasing its original audit history or allowing a second reversal', function () {
    $staff = User::factory()->create();
    $patient = Patient::factory()->create(['patient_number' => 'PAT-DISPENSE-002']);
    $prescription = Prescription::factory()->create(['patient_id' => $patient->id]);
    $supply = MedicalSupply::factory()->create(['quantity_on_hand' => 10]);

    Livewire::actingAs($staff)->test(Prescriptions::class)
        ->call('openSupplyDispense', $prescription->id)
        ->set('dispenseSupplyIds', [(string) $supply->id])
        ->set("dispenseQuantities.{$supply->id}", '4')
        ->call('dispenseSupplies')
        ->assertHasNoErrors();

    $original = MedicalSupplyDispense::query()->firstOrFail();
    Livewire::actingAs($staff)->test(MedicalSupplies::class)
        ->call('prepareReversal', $original->id)
        ->set('reversalReason', 'Correction after returned supplies')
        ->call('reverseDispense')
        ->assertHasNoErrors()
        ->assertSee('original history was retained');

    expect($supply->fresh()->quantity_on_hand)->toBe(10);
    $this->assertDatabaseHas('medical_supply_dispenses', [
        'id' => $original->id,
        'reversal_of_dispense_id' => null,
    ]);
    $this->assertDatabaseHas('medical_supply_dispenses', [
        'reversal_of_dispense_id' => $original->id,
        'notes' => 'Correction after returned supplies',
    ]);
    $this->assertDatabaseCount('medical_supply_dispenses', 2);
    $this->assertDatabaseCount('medical_supply_transactions', 2);

    Livewire::actingAs($staff)->test(MedicalSupplies::class)
        ->call('prepareReversal', $original->id)
        ->assertHasErrors('reversingDispenseId');

    expect($supply->fresh()->quantity_on_hand)->toBe(10);
    $this->assertDatabaseCount('medical_supply_dispenses', 2);
});

it('shows a dedicated history table without exposing sku or status fields', function () {
    $staff = User::factory()->create();

    Livewire::actingAs($staff)->test(MedicalSupplies::class)
        ->assertSee('Medical Supplies Usage History')
        ->assertDontSee('SKU')
        ->assertDontSee('Status')
        ->assertSee('Medical supplies');
});
