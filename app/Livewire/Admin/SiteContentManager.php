<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Models\Branch;
use App\Models\Setting;
use App\Models\SiteContent;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Site content: home banners, editable pages, SEO fields, opening-hours
 * display copy. Opening hours themselves live in BranchManager; this
 * screen edits the text shown around them.
 */
#[Layout('admin.layout')]
#[Title('Site content — PredictChain Admin')]
final class SiteContentManager extends Component
{
    public ?int $editingId = null;

    public array $form = [];

    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', Setting::class);
        $this->resetForm();
    }

    public function resetForm(): void
    {
        $this->editingId = null;
        $this->form = [
            'key' => '', 'type' => 'banner', 'title' => '', 'body' => '',
            'image_url' => '', 'link_url' => '', 'meta_title' => '', 'meta_description' => '',
            'sort_order' => 0, 'is_active' => true, 'starts_at' => '', 'ends_at' => '',
        ];
    }

    public function editContent(int $id): void
    {
        $content = SiteContent::findOrFail($id);
        $this->editingId = $content->id;
        $this->form = [
            'key' => $content->key, 'type' => $content->type, 'title' => $content->title ?? '',
            'body' => $content->body ?? '', 'image_url' => $content->image_url ?? '',
            'link_url' => $content->link_url ?? '', 'meta_title' => $content->meta_title ?? '',
            'meta_description' => $content->meta_description ?? '', 'sort_order' => $content->sort_order,
            'is_active' => $content->is_active,
            'starts_at' => $content->starts_at?->format('Y-m-d\TH:i') ?? '',
            'ends_at' => $content->ends_at?->format('Y-m-d\TH:i') ?? '',
        ];
    }

    public function save(): void
    {
        Gate::authorize('update', Setting::class);
        $data = $this->validate([
            'form.key' => ['required', 'string', 'max:80', 'alpha_dash'],
            'form.type' => ['required', 'in:banner,page,seo'],
            'form.title' => ['nullable', 'string', 'max:160'],
            'form.body' => ['nullable', 'string', 'max:10000'],
            'form.image_url' => ['nullable', 'url', 'max:500'],
            'form.link_url' => ['nullable', 'string', 'max:500'],
            'form.meta_title' => ['nullable', 'string', 'max:160'],
            'form.meta_description' => ['nullable', 'string', 'max:300'],
            'form.sort_order' => ['integer', 'min:0'],
            'form.starts_at' => ['nullable', 'date'],
            'form.ends_at' => ['nullable', 'date', 'after_or_equal:form.starts_at'],
        ])['form'];

        $attrs = [
            'type' => $data['type'], 'title' => $data['title'] ?: null, 'body' => $data['body'] ?: null,
            'image_url' => $data['image_url'] ?: null, 'link_url' => $data['link_url'] ?: null,
            'meta_title' => $data['meta_title'] ?: null, 'meta_description' => $data['meta_description'] ?: null,
            'sort_order' => $data['sort_order'], 'is_active' => (bool) ($data['is_active'] ?? false),
            'starts_at' => $data['starts_at'] ?: null, 'ends_at' => $data['ends_at'] ?: null,
        ];

        if ($this->editingId !== null) {
            SiteContent::findOrFail($this->editingId)->update($attrs);
        } else {
            SiteContent::create(array_merge(['key' => $data['key']], $attrs));
        }

        $this->notice = 'Content saved.';
        $this->resetForm();
    }

    public function deleteContent(int $id): void
    {
        SiteContent::findOrFail($id)->delete();
        $this->notice = 'Content deleted.';
    }

    public function render()
    {
        return view('livewire.admin.site-content-manager', [
            'contents' => SiteContent::orderBy('type')->orderBy('sort_order')->get(),
            'branches' => Branch::with('openingHours')->orderBy('name')->get(),
        ]);
    }
}
