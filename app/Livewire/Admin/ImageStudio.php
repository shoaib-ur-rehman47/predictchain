<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Jobs\BulkGenerateImages;
use App\Models\Item;
use App\Models\ItemImage;
use App\Services\Images\ImageStudioService;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Image Studio: per-item prompt builder (dropdowns, live prompt preview),
 * 4-variant generation, approve / regenerate / refine, brand style lock,
 * seed + prompt history with revert, bulk generation with cost estimate.
 * Generated images are pending until a human approves them — nothing
 * here ever flips an image live on its own.
 */
#[Layout('admin.layout')]
#[Title('Image Studio — PredictChain Admin')]
final class ImageStudio extends Component
{
    public ?int $selectedItemId = null;

    public string $keyIngredients = '';

    public string $presentation = 'on a charcoal ceramic plate';

    public string $cameraAngle = '45-degree angle, close crop';

    public string $lighting = 'warm directional daylight, soft shadows';

    public string $background = 'matte charcoal surface with a mustard napkin';

    public string $mood = 'bold street-food poster, appetizing, high contrast';

    public ?int $seed = null;

    public int $angle = 0;

    public string $refineInstruction = '';

    public bool $ingredientConfirmed = false;

    public ?int $comparingId = null;

    public string $notice = '';

    public string $error = '';

    public ?int $bulkEstimateMinor = null;

    public int $bulkItemCount = 0;

    public function mount(): void
    {
        Gate::authorize('viewAny', Item::class);
        $first = Item::orderBy('name')->first();
        if ($first !== null) {
            $this->selectItem($first->id);
        }
    }

    public function selectItem(int $id): void
    {
        $item = Item::with('images')->findOrFail($id);
        $this->selectedItemId = $item->id;
        $this->keyIngredients = $item->description ?? $item->name;
        $this->seed = random_int(1, 999999);
        $this->refineInstruction = '';
        $this->ingredientConfirmed = false;
        $this->comparingId = null;
        $this->bulkEstimateMinor = null;
    }

    /** Live preview of the exact prompt that will be sent. */
    public function previewPrompt(): string
    {
        $item = $this->selectedItemId !== null ? Item::find($this->selectedItemId) : null;
        if ($item === null) {
            return '';
        }

        $request = app(ImageStudioService::class)->buildRequest($item, $this->options(), auth()->id());

        return $request->buildPrompt();
    }

    private function options(): array
    {
        return [
            'key_ingredients' => $this->keyIngredients,
            'presentation' => $this->presentation,
            'camera_angle' => $this->cameraAngle,
            'lighting' => $this->lighting,
            'background' => $this->background,
            'mood' => $this->mood,
            'seed' => $this->seed,
        ];
    }

    public function generate(ImageStudioService $studio): void
    {
        $item = Item::findOrFail($this->selectedItemId);
        Gate::authorize('update', $item);
        $this->error = '';

        $request = $studio->buildRequest($item, $this->options(), auth()->id());
        try {
            $rows = $studio->generateForItem($item, $request, $this->angle);
        } catch (\Throwable $e) {
            $this->error = $e->getMessage();

            return;
        }

        $this->notice = count($rows).' variants generated. Review them below — none is live until you approve one.';
    }

    public function refine(ImageStudioService $studio, int $imageId): void
    {
        $image = ItemImage::findOrFail($imageId);
        $item = $image->item;
        Gate::authorize('update', $item);
        if (trim($this->refineInstruction) === '') {
            $this->error = 'Write a refinement first, e.g. “make the cheese meltier”.';

            return;
        }
        $this->error = '';

        $request = $studio->buildRequest($item, $this->options(), auth()->id())
            ->withRefinement($this->refineInstruction, $this->seed);
        try {
            $studio->generateForItem($item, $request, $image->angle);
        } catch (\Throwable $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->notice = 'Refined variants generated from the same seed.';
        $this->refineInstruction = '';
    }

    public function approve(ImageStudioService $studio, int $imageId): void
    {
        $image = ItemImage::findOrFail($imageId);
        Gate::authorize('update', $image->item);
        if (! $this->ingredientConfirmed) {
            $this->error = 'Tick “image matches the actual recipe” before approving. The picture must show what the customer actually gets.';

            return;
        }
        try {
            $studio->approve($image, auth()->id(), true);
        } catch (\Throwable $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->notice = 'Approved — this image is now live for the item.';
        $this->ingredientConfirmed = false;
    }

    public function reject(ImageStudioService $studio, int $imageId): void
    {
        $image = ItemImage::findOrFail($imageId);
        Gate::authorize('update', $image->item);
        $studio->reject($image);
        $this->notice = 'Variant rejected. It stays in history.';
    }

    public function revert(ImageStudioService $studio): void
    {
        $item = Item::findOrFail($this->selectedItemId);
        Gate::authorize('update', $item);
        $previous = $studio->revertToPrevious($item, $this->angle);
        $this->notice = $previous !== null
            ? 'Reverted to the previous approved image.'
            : 'There is no earlier approved image to revert to.';
    }

    public function compare(int $imageId): void
    {
        $this->comparingId = $imageId;
    }

    public function estimateBulk(ImageStudioService $studio): void
    {
        $items = Item::whereDoesntHave('images', fn ($q) => $q->where('status', 'approved'))->get();
        $this->bulkItemCount = $items->count();
        $this->bulkEstimateMinor = $studio->estimateBulkCost($items->all());
    }

    public function startBulkGenerate(): void
    {
        $items = Item::whereDoesntHave('images', fn ($q) => $q->where('status', 'approved'))
            ->limit((int) config('image-generation.bulk_max_items_per_run', 50))
            ->pluck('id')->all();

        if ($items === []) {
            $this->notice = 'Every item already has an approved image.';

            return;
        }

        BulkGenerateImages::dispatch($items, $this->options(), auth()->id());
        $this->notice = count($items).' items queued for generation. Variants arrive as pending — approve each one before it goes live.';
        $this->bulkEstimateMinor = null;
    }

    public function render(ImageStudioService $studio)
    {
        $item = $this->selectedItemId !== null ? Item::with('images.creator')->find($this->selectedItemId) : null;

        return view('livewire.admin.image-studio', [
            'items' => Item::orderBy('name')->get(['id', 'name']),
            'item' => $item,
            'pending' => $item !== null ? $item->images()->where('status', 'pending')->orderByDesc('created_at')->get() : collect(),
            'approved' => $item !== null ? $item->images()->where('status', 'approved')->orderBy('angle')->get() : collect(),
            'history' => $item !== null ? $studio->history($item) : collect(),
            'comparing' => $this->comparingId !== null ? ItemImage::find($this->comparingId) : null,
            'presentations' => ImageStudioService::PRESENTATIONS,
            'cameraAngles' => ImageStudioService::CAMERA_ANGLES,
            'lightings' => ImageStudioService::LIGHTING,
            'backgrounds' => ImageStudioService::BACKGROUNDS,
            'styleLock' => ImageStudioService::styleLock(),
            'promptPreview' => $this->previewPrompt(),
            'negativePrompt' => ImageStudioService::NEGATIVE_PROMPT,
            'missingImagesCount' => Item::whereDoesntHave('images', fn ($q) => $q->where('status', 'approved'))->count(),
        ]);
    }
}
