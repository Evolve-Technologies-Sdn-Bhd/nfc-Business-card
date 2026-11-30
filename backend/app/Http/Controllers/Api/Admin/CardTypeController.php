<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\CardType;
use App\Models\CheckoutSetting;
use App\Services\FileUploadService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Admin management of physical card types and checkout shipping settings
 * (Configuration → Plan Pricing).
 */
class CardTypeController extends Controller
{
    public function index()
    {
        return response()->json([
            'success' => true,
            'data' => CardType::ordered()->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['slug'] = $this->uniqueSlug($data['name']);
        $data['sort_order'] ??= (int) CardType::max('sort_order') + 1;

        $cardType = DB::transaction(function () use ($data) {
            $cardType = CardType::create($data);
            $this->syncDefault($cardType);
            return $cardType;
        });

        Log::info('Card type created', ['card_type_id' => $cardType->id, 'by' => auth()->id()]);

        return response()->json([
            'success' => true,
            'message' => 'Card type created',
            'data' => $cardType->fresh(),
        ], 201);
    }

    public function update(Request $request, CardType $cardType)
    {
        $data = $this->validated($request, $cardType);

        $error = $this->guardLastActive($cardType, $data);
        if ($error) {
            return response()->json(['success' => false, 'message' => $error], 422);
        }

        DB::transaction(function () use ($cardType, $data) {
            $cardType->update($data);
            $this->syncDefault($cardType);
        });

        Log::info('Card type updated', [
            'card_type_id' => $cardType->id,
            'price' => $cardType->price,
            'by' => auth()->id(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Card type updated',
            'data' => $cardType->fresh(),
        ]);
    }

    public function destroy(CardType $cardType)
    {
        $error = $this->guardLastActive($cardType, ['is_active' => false]);
        if ($error) {
            return response()->json(['success' => false, 'message' => $error], 422);
        }

        DB::transaction(function () use ($cardType) {
            $wasDefault = $cardType->is_default;
            $this->deleteStoredImage($cardType->front_image_url);
            $this->deleteStoredImage($cardType->back_image_url);
            $cardType->delete();
            if ($wasDefault) {
                CardType::active()->ordered()->first()?->update(['is_default' => true]);
            }
        });

        Log::info('Card type deleted', ['card_type_id' => $cardType->id, 'by' => auth()->id()]);

        return response()->json(['success' => true, 'message' => 'Card type deleted']);
    }

    /**
     * Upload the front or back photo shown on the homepage materials section.
     */
    public function uploadImage(Request $request, CardType $cardType, FileUploadService $uploads)
    {
        $request->validate([
            'side' => 'required|in:front,back',
            'image' => 'required|file|max:5120',
        ]);

        $file = $request->file('image');
        if (!$uploads->validateImage($file, 5120)) {
            return response()->json([
                'success' => false,
                'message' => 'Upload a JPG, PNG, GIF or WebP image up to 5 MB.',
            ], 422);
        }

        $column = $request->side . '_image_url';
        $extension = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        $path = 'card-types/' . $cardType->slug . '-' . $request->side . '-' . time() . '.' . $extension;
        Storage::disk('public')->putFileAs('card-types', $file, basename($path));

        $this->deleteStoredImage($cardType->{$column});
        $cardType->update([$column => Storage::url($path)]);

        Log::info('Card type image uploaded', [
            'card_type_id' => $cardType->id,
            'side' => $request->side,
            'by' => auth()->id(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Image uploaded',
            'data' => $cardType->fresh(),
        ]);
    }

    public function deleteImage(CardType $cardType, string $side)
    {
        abort_unless(in_array($side, ['front', 'back'], true), 404);

        $column = $side . '_image_url';
        $this->deleteStoredImage($cardType->{$column});
        $cardType->update([$column => null]);

        return response()->json([
            'success' => true,
            'message' => 'Image removed',
            'data' => $cardType->fresh(),
        ]);
    }

    /**
     * Public: active card types marked "Show on homepage", for the homepage
     * "Premium card materials" section.
     */
    public function showcase()
    {
        // Only what customers can actually order, and only if marked for the homepage.
        $types = CardType::active()->where('show_on_homepage', true)->ordered()->get()
            ->map(fn (CardType $type) => [
                'id' => $type->id,
                'name' => $type->name,
                'slug' => $type->slug,
                'material' => $type->material,
                'description' => $type->description,
                'price' => (float) $type->price,
                'badge' => $type->badge,
                'finish' => $type->finish,
                'front_image_url' => $type->front_image_url,
                'back_image_url' => $type->back_image_url,
            ])->values();

        return response()->json([
            'success' => true,
            'currency' => config('payment.currency', 'MYR'),
            'data' => $types,
        ]);
    }

    /** Remove a photo this controller stored (local /storage/card-types/ only). */
    private function deleteStoredImage(?string $url): void
    {
        if (!$url) {
            return;
        }
        $prefix = Storage::url('card-types/');
        if (str_starts_with($url, $prefix)) {
            Storage::disk('public')->delete('card-types/' . substr($url, strlen($prefix)));
        }
    }

    public function getSettings()
    {
        return response()->json(['success' => true, 'data' => CheckoutSetting::current()]);
    }

    public function updateSettings(Request $request)
    {
        $data = $request->validate([
            'shipping_fee' => 'required|numeric|min:0|max:10000',
            'shipping_label' => 'nullable|string|max:255',
            'max_card_quantity' => 'required|integer|min:1|max:50',
        ]);

        $settings = CheckoutSetting::current();
        $settings->update($data);

        Log::info('Checkout settings updated', $data + ['by' => auth()->id()]);

        return response()->json([
            'success' => true,
            'message' => 'Shipping settings saved',
            'data' => $settings->fresh(),
        ]);
    }

    private function validated(Request $request, ?CardType $cardType = null): array
    {
        $required = $cardType ? 'sometimes' : 'required';

        return $request->validate([
            'name' => [$required, 'string', 'max:100',
                Rule::unique('card_types', 'name')->ignore($cardType?->id)],
            'material' => 'nullable|string|max:100',
            'description' => 'nullable|string|max:1000',
            'price' => "{$required}|numeric|min:0|max:100000",
            'badge' => 'nullable|string|max:50',
            'finish' => ['sometimes', Rule::in(CardType::FINISHES)],
            'is_active' => 'sometimes|boolean',
            'is_default' => 'sometimes|boolean',
            'show_on_homepage' => 'sometimes|boolean',
            'sort_order' => 'sometimes|integer|min:0|max:10000',
        ]);
    }

    /**
     * Checkout needs at least one active card type; refuse to turn off the last one.
     */
    private function guardLastActive(CardType $cardType, array $data): ?string
    {
        $deactivating = $cardType->is_active
            && array_key_exists('is_active', $data)
            && !$data['is_active'];

        if ($deactivating && CardType::active()->where('id', '!=', $cardType->id)->doesntExist()) {
            return 'At least one card type must stay active, or customers cannot check out.';
        }

        return null;
    }

    /**
     * Keep exactly one default: the one just marked, and never an inactive one.
     */
    private function syncDefault(CardType $cardType): void
    {
        $cardType->refresh();

        if ($cardType->is_default && !$cardType->is_active) {
            $cardType->update(['is_default' => false]);
        }

        if ($cardType->is_default) {
            CardType::where('id', '!=', $cardType->id)->update(['is_default' => false]);
            return;
        }

        if (CardType::active()->where('is_default', true)->doesntExist()) {
            CardType::active()->ordered()->first()?->update(['is_default' => true]);
        }
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'card';
        $slug = $base;
        $i = 2;
        while (CardType::where('slug', $slug)->exists()) {
            $slug = "{$base}-{$i}";
            $i++;
        }
        return $slug;
    }
}
