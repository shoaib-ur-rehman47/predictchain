<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Models\Branch;
use App\Models\DeliveryZone;
use App\Models\Holiday;
use App\Models\OpeningHour;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('admin.layout')]
#[Title('Branches — PredictChain Admin')]
final class BranchManager extends Component
{
    public ?int $branchId = null;

    public array $branchForm = [];

    public array $hours = []; // [day => ['opens_at','closes_at','is_closed']]

    public array $zoneForm = [];

    public ?int $editingZoneId = null;

    public array $holidayForm = [];

    public string $notice = '';

    public string $error = '';

    private const DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

    public function mount(): void
    {
        Gate::authorize('viewAny', Branch::class);
        $first = Branch::orderBy('id')->first();
        if ($first !== null) {
            $this->selectBranch($first->id);
        }
    }

    public function selectBranch(int $id, bool $scroll = false): void
    {
        $branch = Branch::with(['openingHours', 'deliveryZones', 'holidays'])->findOrFail($id);
        Gate::authorize('view', $branch);
        $this->branchId = $branch->id;
        $this->branchForm = [
            'name' => $branch->name, 'phone' => $branch->phone ?? '', 'address' => $branch->address ?? '',
            'city' => $branch->city, 'latitude' => $branch->latitude, 'longitude' => $branch->longitude,
            'is_active' => $branch->is_active, 'accepts_delivery' => $branch->accepts_delivery,
            'accepts_pickup' => $branch->accepts_pickup, 'accepts_dine_in' => $branch->accepts_dine_in,
            'tax_percent' => $branch->tax_percent, 'service_charge_percent' => $branch->service_charge_percent,
        ];
        $this->hours = [];
        foreach (range(0, 6) as $day) {
            $row = $branch->openingHours->firstWhere('day_of_week', $day);
            $this->hours[$day] = [
                'opens_at' => $row ? substr((string) $row->opens_at, 0, 5) : '11:00',
                'closes_at' => $row ? substr((string) $row->closes_at, 0, 5) : '23:00',
                'is_closed' => $row ? (bool) $row->is_closed : false,
            ];
        }
        $this->zoneForm = ['name' => '', 'radius_km' => '', 'polygon' => '', 'fee' => '150', 'minimum_order' => '500', 'is_active' => true];
        $this->editingZoneId = null;
        $this->holidayForm = ['date' => '', 'reason' => ''];
        if ($scroll) {
            $this->dispatch('scroll-to-edit-form', id: 'branch-edit-form', focus: 'br-name');
        }
    }

    public function saveBranch(): void
    {
        $branch = Branch::findOrFail($this->branchId);
        Gate::authorize('update', $branch);
        $data = $this->validate([
            'branchForm.name' => ['required', 'string', 'max:120'],
            'branchForm.phone' => ['nullable', 'string', 'max:20'],
            'branchForm.address' => ['nullable', 'string', 'max:500'],
            'branchForm.city' => ['required', 'string', 'max:80'],
            'branchForm.latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'branchForm.longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'branchForm.is_active' => ['boolean'],
            'branchForm.accepts_delivery' => ['boolean'],
            'branchForm.accepts_pickup' => ['boolean'],
            'branchForm.accepts_dine_in' => ['boolean'],
            'branchForm.tax_percent' => ['integer', 'min:0', 'max:100'],
            'branchForm.service_charge_percent' => ['integer', 'min:0', 'max:100'],
        ])['branchForm'];

        $branch->update([
            'name' => $data['name'], 'phone' => $data['phone'] ?: null, 'address' => $data['address'] ?: null,
            'city' => $data['city'], 'latitude' => $data['latitude'] ?: null, 'longitude' => $data['longitude'] ?: null,
            'is_active' => (bool) ($data['is_active'] ?? false),
            'accepts_delivery' => (bool) ($data['accepts_delivery'] ?? false),
            'accepts_pickup' => (bool) ($data['accepts_pickup'] ?? false),
            'accepts_dine_in' => (bool) ($data['accepts_dine_in'] ?? false),
            'tax_percent' => $data['tax_percent'], 'service_charge_percent' => $data['service_charge_percent'],
        ]);
        $this->notice = 'Branch saved.';
    }

    public function createBranch(): void
    {
        Gate::authorize('create', Branch::class);
        $this->validate(['branchForm.name' => ['required', 'string', 'max:120']]);
        $branch = Branch::create([
            'name' => $this->branchForm['name'], 'slug' => Str::slug($this->branchForm['name']),
            'city' => $this->branchForm['city'] ?? 'Karachi',
        ]);
        $this->selectBranch($branch->id);
        $this->notice = "Branch “{$branch->name}” created. Set its hours and zones below.";
    }

    public function saveHours(): void
    {
        $branch = Branch::findOrFail($this->branchId);
        Gate::authorize('update', $branch);
        $this->validate([
            'hours.*.opens_at' => ['required', 'date_format:H:i'],
            'hours.*.closes_at' => ['required', 'date_format:H:i'],
        ]);
        foreach ($this->hours as $day => $row) {
            OpeningHour::updateOrCreate(
                ['branch_id' => $branch->id, 'day_of_week' => (int) $day],
                ['opens_at' => $row['opens_at'], 'closes_at' => $row['closes_at'], 'is_closed' => (bool) ($row['is_closed'] ?? false)],
            );
        }
        $this->notice = 'Opening hours saved.';
    }

    public function saveZone(): void
    {
        $branch = Branch::findOrFail($this->branchId);
        Gate::authorize('update', $branch);
        $data = $this->validate([
            'zoneForm.name' => ['required', 'string', 'max:80'],
            'zoneForm.radius_km' => ['nullable', 'integer', 'min:1', 'max:100'],
            'zoneForm.polygon' => ['nullable', 'string'],
            'zoneForm.fee' => ['required', 'numeric', 'min:0'],
            'zoneForm.minimum_order' => ['required', 'numeric', 'min:0'],
            'zoneForm.is_active' => ['boolean'],
        ])['zoneForm'];

        $polygon = null;
        if (($data['polygon'] ?? '') !== '') {
            $decoded = json_decode($data['polygon'], true);
            if (! is_array($decoded) || count($decoded) < 3) {
                $this->error = 'Polygon must be JSON with at least 3 [lat, lng] points, e.g. [[24.86,67.01],[24.90,67.05],[24.84,67.08]].';

                return;
            }
            $polygon = $decoded;
            $data['radius_km'] = null; // polygon wins over radius
        }

        DeliveryZone::updateOrCreate(
            ['id' => $this->editingZoneId, 'branch_id' => $branch->id],
            ['name' => $data['name'], 'radius_km' => $data['radius_km'] ?: null, 'polygon' => $polygon,
                'fee_minor' => (int) round((float) $data['fee'] * 100),
                'minimum_order_minor' => (int) round((float) $data['minimum_order'] * 100),
                'is_active' => (bool) ($data['is_active'] ?? true)],
        );
        $this->editingZoneId = null;
        $this->zoneForm = ['name' => '', 'radius_km' => '', 'polygon' => '', 'fee' => '150', 'minimum_order' => '500', 'is_active' => true];
        $this->notice = 'Delivery zone saved.';
    }

    public function editZone(int $id): void
    {
        $zone = DeliveryZone::findOrFail($id);
        $this->editingZoneId = $zone->id;
        $this->zoneForm = [
            'name' => $zone->name, 'radius_km' => $zone->radius_km, 'polygon' => $zone->polygon ? json_encode($zone->polygon) : '',
            'fee' => $zone->fee_minor / 100, 'minimum_order' => $zone->minimum_order_minor / 100, 'is_active' => $zone->is_active,
        ];
    }

    public function deleteZone(int $id): void
    {
        DeliveryZone::findOrFail($id)->delete();
        $this->notice = 'Delivery zone deleted.';
    }

    public function addHoliday(): void
    {
        $branch = Branch::findOrFail($this->branchId);
        Gate::authorize('update', $branch);
        $data = $this->validate([
            'holidayForm.date' => ['required', 'date'],
            'holidayForm.reason' => ['nullable', 'string', 'max:120'],
        ])['holidayForm'];
        Holiday::create(['branch_id' => $branch->id, 'date' => $data['date'], 'reason' => $data['reason'] ?: null, 'is_closed' => true]);
        $this->holidayForm = ['date' => '', 'reason' => ''];
        $this->notice = 'Holiday added — the branch will show as closed that day.';
    }

    public function deleteHoliday(int $id): void
    {
        Holiday::findOrFail($id)->delete();
        $this->notice = 'Holiday removed.';
    }

    public function render()
    {
        $branch = $this->branchId !== null ? Branch::with(['deliveryZones', 'holidays'])->find($this->branchId) : null;

        return view('livewire.admin.branch-manager', [
            'branches' => Branch::orderBy('name')->get(),
            'branch' => $branch,
            'days' => self::DAYS,
        ]);
    }
}
