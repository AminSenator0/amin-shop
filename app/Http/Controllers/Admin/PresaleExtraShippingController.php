<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PresaleExtraShipping;
use Illuminate\Http\Request;

class PresaleExtraShippingController extends Controller
{
    public function index(Request $request)
    {
        $query = PresaleExtraShipping::query()
            ->with(['order', 'user'])
            ->latest();

        $status = (string) $request->input('status', '');
        if ($status !== '' && array_key_exists($status, PresaleExtraShipping::STATUSES)) {
            $query->where('status', $status);
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->whereHas('order', fn ($oq) => $oq->where('order_number', 'like', '%'.$search.'%'))
                    ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', '%'.$search.'%'))
                    ->orWhere('id', is_numeric($search) ? (int) $search : 0);
            });
        }

        $shippings = $query->paginate(15)->withQueryString();

        return view('admin.presale.extra-shippings.index', compact('shippings', 'status'));
    }

    public function markShipped(PresaleExtraShipping $presaleExtraShipping)
    {
        if (! $presaleExtraShipping->isPaid() || $presaleExtraShipping->isShipped()) {
            return back()->with('error', 'این پست اضافی در وضعیت قابل ارسال نیست.');
        }

        $presaleExtraShipping->update([
            'status' => PresaleExtraShipping::STATUS_SHIPPED,
            'shipped_at' => now(),
        ]);

        return back()->with('success', 'پست اضافی به «ارسال‌شده» تغییر وضعیت داد.');
    }
}