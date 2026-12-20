<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\ContactRequest;
use App\Mail\ContactMessageMail;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Combo;
use App\Models\Item;
use App\Models\Promotion;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Mail;

/**
 * Public website pages. Data assembly only — no pricing, no cart and no
 * order logic lives here.
 */
class PublicController extends Controller
{
    public function home(): View
    {
        $branchId = (int) config('predictchain.default_branch_id', 1);

        return view('public.home', [
            'featured' => Item::query()->available()->featured()
                ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $branchId))
                ->with(['category', 'images' => fn ($q) => $q->approved()->orderBy('angle'), 'images.media'])
                ->orderBy('sort_order')->limit(6)->get(),
            'categories' => Category::query()->active()->orderBy('sort_order')->limit(6)->get(),
            'combos' => Combo::query()->available()->where('is_featured', true)
                ->with(['comboItems.item'])->orderBy('sort_order')->limit(3)->get()
                ->filter(fn (Combo $combo) => $combo->isLive()),
            'branches' => Branch::query()->active()->with('openingHours')->orderBy('name')->get(),
        ]);
    }

    public function menu(): View
    {
        return view('public.menu');
    }

    public function item(Item $item): View
    {
        $item->load([
            'category',
            'variants' => fn ($q) => $q->available()->orderBy('sort_order'),
            'addonGroups.addons' => fn ($q) => $q->available()->orderBy('name'),
            'images' => fn ($q) => $q->approved()->orderBy('angle'),
            'images.media',
        ]);
        abort_unless($item->is_available, 404);

        $related = Item::query()->available()
            ->where('category_id', $item->category_id)
            ->where('id', '!=', $item->id)
            ->with(['images' => fn ($q) => $q->approved()->orderBy('angle'), 'images.media'])
            ->orderBy('sort_order')->limit(4)->get();

        return view('public.item', ['item' => $item, 'related' => $related]);
    }

    public function deals(): View
    {
        return view('public.deals', [
            'combos' => Combo::query()->available()->with(['comboItems.item'])
                ->orderBy('sort_order')->get()->filter(fn (Combo $combo) => $combo->isLive()),
            'promotions' => Promotion::query()->active()
                ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
                ->orderBy('code')->get()->filter(fn ($p) => $p->isLive()),
        ]);
    }

    public function locations(): View
    {
        return view('public.locations', [
            'branches' => Branch::query()->active()->with(['openingHours', 'holidays'])->orderBy('name')->get(),
        ]);
    }

    public function about(): View
    {
        return view('public.about');
    }

    public function contact(): View
    {
        return view('public.contact', [
            'branches' => Branch::query()->active()->orderBy('name')->get(),
        ]);
    }

    public function storeContact(ContactRequest $request): RedirectResponse
    {
        $data = $request->validated();
        Mail::to((string) config('mail.from.address'))->send(new ContactMessageMail($data));

        return redirect()->route('contact')
            ->with('success', 'Message received. The branch replies within one working day — usually much faster during opening hours.');
    }

    public function terms(): View
    {
        return view('public.terms');
    }

    public function privacy(): View
    {
        return view('public.privacy');
    }

    public function refund(): View
    {
        return view('public.refund');
    }

    public function sitemap(): Response
    {
        $items = Item::query()->available()->orderBy('updated_at', 'desc')->get(['slug', 'updated_at']);
        $categories = Category::query()->active()->get(['slug', 'updated_at']);
        $combos = Combo::query()->available()->get(['slug', 'updated_at']);

        return response()
            ->view('sitemap', ['items' => $items, 'categories' => $categories, 'combos' => $combos])
            ->header('Content-Type', 'application/xml');
    }
}
