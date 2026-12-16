<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\SteamBooking;
use App\Services\SteamBookingService;
use App\Services\TenantContext;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SteamBookingController extends Controller
{
    public function __construct(
        protected SteamBookingService $steamService
    ) {}

    public function portalIndex(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        $tenant = TenantContext::getTenant() ?? $user->tenant;
        abort_unless($tenant && SteamBookingService::isEnabledForTenant($tenant), 404);

        $member = Member::where('tenant_id', $tenant->id)
            ->where(function ($q) use ($user) {
                $q->where('user_id', $user->id);
                if ($user->phone) {
                    $q->orWhere('phone', $user->phone);
                }
            })
            ->first();

        abort_unless($member, 403, 'Member profile not found.');

        $memberGender = SteamBookingService::normalizeGender($member->gender);
        $upcomingDays = $this->steamService->upcomingSteamDays(14);
        $eligibleDays = $memberGender
            ? $upcomingDays->filter(fn ($d) => $d['allowed_gender'] === $memberGender)->values()
            : $upcomingDays;

        $selectedDateStr = $request->query('date');
        if (! $selectedDateStr || ! $upcomingDays->contains('date', $selectedDateStr)) {
            $selectedDateStr = $eligibleDays->first()['date'] ?? $upcomingDays->first()['date'];
        }
        $selectedDate = Carbon::parse($selectedDateStr);
        $allowedGender = SteamBookingService::allowedGenderForDate($selectedDate);

        $slots = $this->steamService->getDaySlots($tenant, $selectedDate, $member->id);
        $myDayBooking = SteamBooking::where('tenant_id', $tenant->id)
            ->where('member_id', $member->id)
            ->whereDate('booking_date', $selectedDateStr)
            ->whereIn('status', ['BOOKED', 'ATTENDED'])
            ->first();

        $myUpcomingBookings = SteamBooking::where('tenant_id', $tenant->id)
            ->where('member_id', $member->id)
            ->whereDate('booking_date', '>=', now()->toDateString())
            ->whereIn('status', ['BOOKED', 'ATTENDED'])
            ->orderBy('booking_date')
            ->orderBy('slot_hour')
            ->get();

        return view('app.portal.steam', compact(
            'tenant',
            'member',
            'memberGender',
            'upcomingDays',
            'selectedDateStr',
            'selectedDate',
            'allowedGender',
            'slots',
            'myDayBooking',
            'myUpcomingBookings'
        ));
    }

    public function portalBook(Request $request): RedirectResponse
    {
        $user = $request->user();
        $tenant = TenantContext::getTenant() ?? $user->tenant;
        abort_unless($tenant && SteamBookingService::isEnabledForTenant($tenant), 404);

        $member = Member::where('tenant_id', $tenant->id)
            ->where(function ($q) use ($user) {
                $q->where('user_id', $user->id);
                if ($user->phone) {
                    $q->orWhere('phone', $user->phone);
                }
            })
            ->firstOrFail();

        $validated = $request->validate([
            'booking_date' => 'required|date',
            'slot_hour' => 'required|integer',
        ]);

        $this->steamService->bookSlot(
            $tenant,
            $member,
            $validated['booking_date'],
            (int) $validated['slot_hour']
        );

        $slotLabel = SteamBookingService::slots()[(int) $validated['slot_hour']]['label'] ?? '';

        return redirect()
            ->route('app.portal.steam.index', ['date' => $validated['booking_date']])
            ->with('success', "Steam slot booked for {$slotLabel}!");
    }

    public function portalCancel(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        $tenant = TenantContext::getTenant() ?? $user->tenant;
        abort_unless($tenant && SteamBookingService::isEnabledForTenant($tenant), 404);

        $member = Member::where('tenant_id', $tenant->id)
            ->where(function ($q) use ($user) {
                $q->where('user_id', $user->id);
                if ($user->phone) {
                    $q->orWhere('phone', $user->phone);
                }
            })
            ->firstOrFail();

        $booking = SteamBooking::where('tenant_id', $tenant->id)
            ->where('member_id', $member->id)
            ->findOrFail($id);

        if ($booking->status === 'BOOKED') {
            $booking->update([
                'status' => 'CANCELLED',
                'cancelled_at' => now(),
            ]);
        }

        return back()->with('success', 'Steam booking cancelled.');
    }

    public function adminIndex(Request $request): View
    {
        $tenant = TenantContext::getTenant() ?? $request->user()->tenant;
        abort_unless($tenant && SteamBookingService::isEnabledForTenant($tenant), 404);

        $upcomingDays = $this->steamService->upcomingSteamDays(14);
        $selectedDateStr = $request->query('date') ?: ($upcomingDays->first()['date'] ?? now()->toDateString());
        $selectedDate = Carbon::parse($selectedDateStr);
        $allowedGender = SteamBookingService::allowedGenderForDate($selectedDate);

        $slots = $this->steamService->getDaySlots($tenant, $selectedDate);
        $bookings = SteamBooking::where('tenant_id', $tenant->id)
            ->with('member')
            ->whereDate('booking_date', $selectedDateStr)
            ->whereIn('status', ['BOOKED', 'ATTENDED'])
            ->orderBy('slot_hour')
            ->orderBy('id')
            ->get()
            ->groupBy('slot_hour');

        $slotCapacity = SteamBookingService::maxPerSlot($tenant);

        return view('app.steam.index', compact(
            'tenant',
            'upcomingDays',
            'selectedDateStr',
            'selectedDate',
            'allowedGender',
            'slots',
            'bookings',
            'slotCapacity'
        ));
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? $request->user()->tenant;
        abort_unless($tenant && SteamBookingService::isEnabledForTenant($tenant), 404);

        $validated = $request->validate([
            'steam_slot_capacity' => 'required|integer|min:1|max:20',
        ]);

        $settings = $tenant->settings ?? [];
        $settings['steam_slot_capacity'] = (int) $validated['steam_slot_capacity'];
        $tenant->update(['settings' => $settings]);

        return back()->with('success', "Max members per hourly Steam slot updated to {$validated['steam_slot_capacity']}.");
    }

    public function updateStatus(Request $request, int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? $request->user()->tenant;
        abort_unless($tenant && SteamBookingService::isEnabledForTenant($tenant), 404);

        $validated = $request->validate([
            'status' => 'required|in:ATTENDED,CANCELLED',
        ]);

        $booking = SteamBooking::where('tenant_id', $tenant->id)->findOrFail($id);
        $booking->update([
            'status' => $validated['status'],
            'cancelled_at' => $validated['status'] === 'CANCELLED' ? now() : null,
        ]);

        return back()->with('success', 'Steam booking updated.');
    }
}
