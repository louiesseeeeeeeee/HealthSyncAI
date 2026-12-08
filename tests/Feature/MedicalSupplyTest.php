<?php

use App\Livewire\MedicalSupplies;
use App\Models\MedicalSupply;
use App\Models\Patient;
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
        ->set('sku', 'SUP-GLOVE-001')
        ->set('unit', 'box')
        ->set('reorderLevel', '3')
        ->call('saveSupply')
        ->assertHasNoErrors();

    $supply = MedicalSupply::query()->where('sku', 'SUP-GLOVE-001')->firstOrFail();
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
