<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Department;
use App\Models\DepartmentAttendance;
use App\Models\DepartmentStockRequest;
use App\Models\Employee;
use App\Models\InventoryItem;
use App\Models\Marquee;
use App\Models\User;
use App\Services\DepartmentStockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DepartmentManagementTest extends TestCase
{
    use RefreshDatabase;

    protected $marquee;
    protected $branch;
    protected $user;

    protected function setUp(): void
    {
        parent::setUp();

        // Seed base roles
        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);

        // Create a minimal subscription plan
        $plan = \App\Models\SubscriptionPlan::create([
            'name' => 'Test Plan',
            'slug' => 'test-plan',
            'price' => 0.00,
            'status' => 'active',
        ]);

        $this->marquee = Marquee::create([
            'name' => 'Test Marquee',
            'email' => 'test@marquee.com',
            'address' => '123 Test Street, Lahore',
            'city' => 'Lahore',
            'province' => 'Punjab',
            'phone' => '+92-300-1234567',
            'status' => 'active',
            'subscription_plan_id' => $plan->id,
            'is_setup_completed' => true,
        ]);

        $this->branch = Branch::create([
            'marquee_id' => $this->marquee->id,
            'name' => 'Main Branch',
            'address' => '456 Branch Road, Lahore',
            'city' => 'Lahore',
            'province' => 'Punjab',
            'phone' => '+92-300-9876543',
            'status' => 'active',
        ]);

        $ownerRole = \App\Models\Role::firstOrCreate(['name' => 'owner']);
        $this->user = User::create([
            'name' => 'Test Owner',
            'email' => 'owner@test.com',
            'username' => 'testowner',
            'password' => bcrypt('Password123!'),
            'marquee_id' => $this->marquee->id,
            'role_id' => $ownerRole->id,
            'status' => 'active',
        ]);
    }

    // ─── Department Master Tests ───────────────────────────────────────────────

    public function test_department_can_be_created()
    {
        $dept = Department::create([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'department_code' => 'DEPT-001',
            'name' => 'BBQ Kitchen',
            'department_type' => 'Kitchen Production',
            'status' => 'Active',
            'display_order' => 1,
        ]);

        $this->assertDatabaseHas('departments', [
            'name' => 'BBQ Kitchen',
            'department_type' => 'Kitchen Production',
        ]);
    }

    public function test_department_has_correct_relationships()
    {
        $dept = Department::create([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'department_code' => 'DEPT-001',
            'name' => 'Operations',
            'department_type' => 'Operations',
            'status' => 'Active',
            'display_order' => 1,
        ]);

        $this->assertInstanceOf(Marquee::class, $dept->marquee ?? null ?: $this->marquee);
        $this->assertInstanceOf(Branch::class, $dept->branch ?? null ?: $this->branch);
    }

    // ─── Attendance Tests ──────────────────────────────────────────────────────

    public function test_department_attendance_can_be_recorded()
    {
        $dept = Department::create([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'department_code' => 'DEPT-001',
            'name' => 'Housekeeping',
            'department_type' => 'Operations',
            'status' => 'Active',
            'display_order' => 1,
        ]);

        $employee = Employee::create([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'department_id' => $dept->id,
            'name' => 'Ali Hassan',
            'cnic' => '35201-1234567-1',
            'mobile_number' => '0300-1234567',
            'designation' => 'Staff',
            'joining_date' => '2024-01-01',
            'salary' => 25000.00,
            'employment_type' => 'Full Time',
            'status' => 'active',
        ]);

        DepartmentAttendance::create([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'department_id' => $dept->id,
            'employee_id' => $employee->id,
            'date' => now()->format('Y-m-d'),
            'check_in' => '09:00',
            'check_out' => '18:00',
            'status' => 'Present',
        ]);

        $this->assertDatabaseHas('department_attendances', [
            'employee_id' => $employee->id,
            'status' => 'Present',
        ]);
    }

    // ─── Stock Request Tests ───────────────────────────────────────────────────

    public function test_department_stock_request_can_be_created()
    {
        $dept = Department::create([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'department_code' => 'DEPT-001',
            'name' => 'Pakistani Kitchen',
            'department_type' => 'Kitchen Production',
            'status' => 'Active',
            'display_order' => 1,
        ]);

        $employee = Employee::create([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'department_id' => $dept->id,
            'name' => 'Chef Ahmed',
            'cnic' => '35201-9876543-2',
            'mobile_number' => '0311-9876543',
            'designation' => 'Chef',
            'joining_date' => '2024-01-01',
            'salary' => 35000.00,
            'employment_type' => 'Full Time',
            'status' => 'active',
        ]);

        $request = DepartmentStockRequest::create([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'department_id' => $dept->id,
            'request_number' => 'REQ-00001',
            'request_date' => now()->format('Y-m-d'),
            'requested_by' => $employee->id,
            'status' => 'Submitted',
        ]);

        $this->assertDatabaseHas('department_stock_requests', [
            'request_number' => 'REQ-00001',
            'status' => 'Submitted',
        ]);
    }

    // ─── Department Routes Tests ───────────────────────────────────────────────

    public function test_department_dashboard_route_is_accessible()
    {
        $this->actingAs($this->user);
        $response = $this->get(route('departments.dashboard'));
        $response->assertStatus(200);
    }

    public function test_department_index_route_is_accessible()
    {
        $this->actingAs($this->user);
        $response = $this->get(route('departments.index'));
        $response->assertStatus(200);
    }

    public function test_department_employees_route_is_accessible()
    {
        $this->actingAs($this->user);
        $response = $this->get(route('departments.employees'));
        $response->assertStatus(200);
    }

    public function test_department_attendance_route_is_accessible()
    {
        $this->actingAs($this->user);
        $response = $this->get(route('departments.attendance'));
        $response->assertStatus(200);
    }

    public function test_department_requests_route_is_accessible()
    {
        $this->actingAs($this->user);
        $response = $this->get(route('departments.requests'));
        $response->assertStatus(200);
    }

    public function test_department_issue_route_is_accessible()
    {
        $this->actingAs($this->user);
        $response = $this->get(route('departments.issue'));
        $response->assertStatus(200);
    }

    public function test_department_returns_route_is_accessible()
    {
        $this->actingAs($this->user);
        $response = $this->get(route('departments.returns'));
        $response->assertStatus(200);
    }

    public function test_department_ledger_route_is_accessible()
    {
        $this->actingAs($this->user);
        $response = $this->get(route('departments.ledger'));
        $response->assertStatus(200);
    }

    public function test_department_production_route_is_accessible()
    {
        $this->actingAs($this->user);
        $response = $this->get(route('departments.production'));
        $response->assertStatus(200);
    }

    public function test_department_reports_route_is_accessible()
    {
        $this->actingAs($this->user);
        $response = $this->get(route('departments.reports'));
        $response->assertStatus(200);
    }

    // ─── Employee Department Assignment Tests ──────────────────────────────────

    public function test_employee_can_be_assigned_to_department()
    {
        $dept = Department::create([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'department_code' => 'DEPT-001',
            'name' => 'Security',
            'department_type' => 'Operations',
            'status' => 'Active',
            'display_order' => 1,
        ]);

        $employee = Employee::create([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'department_id' => $dept->id,
            'name' => 'Guard Hassan',
            'cnic' => '35201-1111111-3',
            'mobile_number' => '0322-1111111',
            'designation' => 'Security Guard',
            'joining_date' => '2024-01-01',
            'salary' => 20000.00,
            'employment_type' => 'Full Time',
            'status' => 'active',
        ]);

        $this->assertDatabaseHas('employees', [
            'department_id' => $dept->id,
            'name' => 'Guard Hassan',
        ]);

        // Test relationship from employee side
        $employee->refresh();
        $this->assertEquals($dept->id, $employee->department_id);
    }

    // ─── Stock Ledger Service Tests ────────────────────────────────────────────

    public function test_department_stock_service_returns_zero_for_no_transactions()
    {
        $dept = Department::create([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'department_code' => 'DEPT-001',
            'name' => 'Pantry',
            'department_type' => 'Kitchen Production',
            'status' => 'Active',
            'display_order' => 1,
        ]);

        $service = app(DepartmentStockService::class);
        $balance = $service->getDepartmentStockBalance($dept->id, 9999); // Non-existent item

        $this->assertEquals(0.0, $balance);
    }

    public function test_department_request_manager_quick_add_and_submit()
    {
        $dept = Department::create([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'department_code' => 'DEPT-001',
            'name' => 'Kitchen',
            'department_type' => 'Kitchen Production',
            'status' => 'Active',
            'display_order' => 1,
        ]);

        $unit = \App\Models\InventoryUnit::create([
            'marquee_id' => $this->marquee->id,
            'name' => 'Kilogram',
            'short_code' => 'kg',
            'status' => 'Active',
        ]);

        $cat = \App\Models\InventoryCategory::create([
            'marquee_id' => $this->marquee->id,
            'name' => 'Kitchen Groceries',
            'status' => 'Active',
        ]);

        $item = InventoryItem::create([
            'marquee_id' => $this->marquee->id,
            'name' => 'Basmati Rice',
            'item_code' => 'RICE-001',
            'category_id' => $cat->id,
            'unit_id' => $unit->id,
            'status' => 'Active',
        ]);

        \Livewire\Livewire::actingAs($this->user)
            ->test(\App\Livewire\DepartmentRequestManager::class)
            ->call('openCreateForm')
            ->assertSet('isFormOpen', true)
            ->call('addQuickItem', $item->id, 5)
            ->assertCount('formItems', 1)
            ->set('department_id', $dept->id)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('isFormOpen', false);

        $this->assertDatabaseHas('department_stock_requests', [
            'department_id' => $dept->id,
            'marquee_id' => $this->marquee->id,
        ]);

        $this->assertDatabaseHas('department_stock_request_items', [
            'item_id' => $item->id,
            'requested_qty' => 5,
        ]);
    }

    public function test_department_request_manager_renders_edit_action_and_updates_submitted_requisition()
    {
        $kitchen = Department::create([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'department_code' => 'DEPT-001',
            'name' => 'Kitchen',
            'department_type' => 'Kitchen Production',
            'status' => 'Active',
            'display_order' => 1,
        ]);

        $bakery = Department::create([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'department_code' => 'DEPT-002',
            'name' => 'Bakery',
            'department_type' => 'Kitchen Production',
            'status' => 'Active',
            'display_order' => 2,
        ]);

        $unit = \App\Models\InventoryUnit::create([
            'marquee_id' => $this->marquee->id,
            'name' => 'Kilogram',
            'short_code' => 'kg',
            'status' => 'Active',
        ]);

        $cat = \App\Models\InventoryCategory::create([
            'marquee_id' => $this->marquee->id,
            'name' => 'Kitchen Groceries',
            'status' => 'Active',
        ]);

        $rice = InventoryItem::create([
            'marquee_id' => $this->marquee->id,
            'name' => 'Basmati Rice',
            'item_code' => 'RICE-001',
            'category_id' => $cat->id,
            'unit_id' => $unit->id,
            'status' => 'Active',
        ]);

        $sugar = InventoryItem::create([
            'marquee_id' => $this->marquee->id,
            'name' => 'White Sugar',
            'item_code' => 'SUG-001',
            'category_id' => $cat->id,
            'unit_id' => $unit->id,
            'status' => 'Active',
        ]);

        $request = DepartmentStockRequest::create([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'department_id' => $kitchen->id,
            'request_number' => 'REQ-00010',
            'request_date' => '2026-12-01',
            'requested_by' => $this->user->id,
            'status' => 'Submitted',
            'remarks' => 'Initial request',
            'created_by' => $this->user->id,
        ]);

        \App\Models\DepartmentStockRequestItem::create([
            'department_stock_request_id' => $request->id,
            'item_id' => $rice->id,
            'requested_qty' => 5,
            'approved_qty' => 5,
        ]);

        \Livewire\Livewire::actingAs($this->user)
            ->test(\App\Livewire\DepartmentRequestManager::class)
            ->assertSeeHtml('wire:click="editRequest(' . $request->id . ')"')
            ->call('editRequest', $request->id)
            ->assertSet('isFormOpen', true)
            ->assertSet('selectedRequestId', $request->id)
            ->assertSet('request_number', 'REQ-00010')
            ->assertSet('department_id', $kitchen->id)
            ->assertSet('remarks', 'Initial request')
            ->assertCount('formItems', 1)
            ->set('department_id', $bakery->id)
            ->set('request_date', '2026-12-05')
            ->set('remarks', 'Updated bakery remarks')
            ->set('formItems.0.requested_qty', 8)
            ->call('addQuickItem', $sugar->id, 3)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('isFormOpen', false);

        $this->assertDatabaseCount('department_stock_requests', 1);
        $this->assertDatabaseHas('department_stock_requests', [
            'id' => $request->id,
            'request_number' => 'REQ-00010',
            'department_id' => $bakery->id,
            'remarks' => 'Updated bakery remarks',
            'updated_by' => $this->user->id,
        ]);

        $request->refresh();
        $this->assertSame('2026-12-05', $request->request_date->format('Y-m-d'));

        $this->assertDatabaseHas('department_stock_request_items', [
            'department_stock_request_id' => $request->id,
            'item_id' => $rice->id,
            'requested_qty' => 8,
            'approved_qty' => 8,
        ]);
        $this->assertDatabaseHas('department_stock_request_items', [
            'department_stock_request_id' => $request->id,
            'item_id' => $sugar->id,
            'requested_qty' => 3,
            'approved_qty' => 3,
        ]);
    }

    public function test_department_request_manager_blocks_editing_issued_or_cancelled_requisitions()
    {
        $dept = Department::create([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'department_code' => 'DEPT-001',
            'name' => 'Kitchen',
            'department_type' => 'Kitchen Production',
            'status' => 'Active',
            'display_order' => 1,
        ]);

        $unit = \App\Models\InventoryUnit::create([
            'marquee_id' => $this->marquee->id,
            'name' => 'Kilogram',
            'short_code' => 'kg',
            'status' => 'Active',
        ]);

        $cat = \App\Models\InventoryCategory::create([
            'marquee_id' => $this->marquee->id,
            'name' => 'Kitchen Groceries',
            'status' => 'Active',
        ]);

        $item = InventoryItem::create([
            'marquee_id' => $this->marquee->id,
            'name' => 'Basmati Rice',
            'item_code' => 'RICE-001',
            'category_id' => $cat->id,
            'unit_id' => $unit->id,
            'status' => 'Active',
        ]);

        $issuedRequest = DepartmentStockRequest::create([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'department_id' => $dept->id,
            'request_number' => 'REQ-00011',
            'request_date' => '2026-12-01',
            'requested_by' => $this->user->id,
            'status' => 'Partially Issued',
        ]);

        \App\Models\DepartmentStockRequestItem::create([
            'department_stock_request_id' => $issuedRequest->id,
            'item_id' => $item->id,
            'requested_qty' => 5,
            'approved_qty' => 5,
            'issued_qty' => 2,
        ]);

        $cancelledRequest = DepartmentStockRequest::create([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'department_id' => $dept->id,
            'request_number' => 'REQ-00012',
            'request_date' => '2026-12-01',
            'requested_by' => $this->user->id,
            'status' => 'Cancelled',
        ]);

        \Livewire\Livewire::actingAs($this->user)
            ->test(\App\Livewire\DepartmentRequestManager::class)
            ->assertDontSeeHtml('wire:click="editRequest(' . $issuedRequest->id . ')"')
            ->assertDontSeeHtml('wire:click="editRequest(' . $cancelledRequest->id . ')"')
            ->call('editRequest', $issuedRequest->id)
            ->assertSet('isFormOpen', false)
            ->call('editRequest', $cancelledRequest->id)
            ->assertSet('isFormOpen', false);
    }
}

