<?php

namespace App\Http\Controllers\Web;

use App\Models\Member;
use App\Models\MemberAgreement;
use App\Models\Tenant;
use App\Services\MemberAgreementService;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WelcomeKitController
{
    public function save(Request $request)
    {
        $invite = ['nullable','string','max:512','regex:~\Ahttps://chat\.whatsapp\.com/[A-Za-z0-9_-]+(?:\?[A-Za-z0-9_=&%-]+)?\z~'];
        $settings = $request->validate([
            'mode' => 'required|in:disabled,common,separate',
            'common' => $invite, 'male' => $invite, 'female' => $invite,
            'app_url' => 'nullable|url:https|max:512',
        ]);
        $tenant = $request->user()->tenant;
        $tenant->update(['settings' => array_replace($tenant->settings ?? [], ['welcome_kit' => $settings])]);

        return redirect()->route('app.settings.index', ['tab'=>'welcome_kit'])->with('success', 'Welcome Kit saved.');
    }

    public static function group(array $settings, ?string $gender): ?string
    {
        return match ($settings['mode'] ?? null) {
            'common' => $settings['common'] ?? null,
            'separate' => match (strtolower(trim((string) $gender))) {
                'male' => $settings['male'] ?? null,
                'female' => $settings['female'] ?? null,
                default => null,
            },
            default => null,
        };
    }

    public function share(Request $request, int $id, MemberAgreementService $agreements)
    {
        $user = $request->user();
        abort_if($user->isMember() || $user->isTrainer(), 403);
        $tenant = TenantContext::getTenant() ?? $user->tenant;
        $member = Member::where('tenant_id', $tenant->id)->findOrFail($id);
        $links = DB::table('member_welcome_links');
        if ($request->input('action') === 'revoke') {
            $links->where('tenant_id', $tenant->id)->where('member_id', $id)->delete();
            return back()->with('success', 'Welcome link revoked.');
        }

        $phone = preg_replace('/\D/', '', (string) $member->phone);
        if (strlen($phone) === 10) {
            $phone = '91'.$phone;
        }
        $membership = $member->memberships()->where('tenant_id', $tenant->id)
            ->where('status', 'ACTIVE')->whereDate('end_date', '>=', today())->latest('id')->first();
        if (!$membership || !preg_match('/^[1-9]\d{9,14}$/', $phone)) {
            return back()->with('error', 'Check the active membership and mobile number before sharing.');
        }
        $agreement = $member->latestAgreement;
        if (!$agreement || ($agreement->isExpired() && !in_array($agreement->status, [MemberAgreement::STATUS_DECLINED, MemberAgreement::STATUS_MEDICAL_REVIEW]))) {
            $agreements->getOrCreateAgreementForMember($member);
        }

        $token = bin2hex(random_bytes(32));
        $links->upsert([[
            'member_id'=>$id, 'tenant_id'=>$tenant->id, 'membership_id'=>$membership->id,
            'token_hash'=>hash('sha256', $token), 'expires_at'=>now()->addDays(7),
            'phone_hash'=>hash_hmac('sha256', (string) $member->phone, config('app.key')),
        ]], ['member_id']);
        $url = route('welcome.kit', $token);
        $message = "Hi {$member->first_name},\n\nWelcome to *{$tenant->name}*!\n\n"
            ."Member ID: {$member->member_code}\nPlan: {$membership->plan->name}\n"
            ."Valid from {$membership->start_date->format('d M Y')} to {$membership->end_date->format('d M Y')}\n\n"
            ."Open your Welcome Kit to view your membership documents and access the member app.\n{$url}\n\n"
            ."Please complete any pending forms before your first workout. This personal link is valid for 7 days. Please do not forward it.";

        return redirect()->away('https://wa.me/'.$phone.'?text='.rawurlencode($message))->header('Cache-Control','private, no-store');
    }

    public function show(string $token)
    {
        $link = DB::table('member_welcome_links')->where('token_hash', hash('sha256', $token))
            ->where('expires_at', '>', now())->first();
        abort_unless($link, 404);
        $tenant = Tenant::where('status', 'ACTIVE')->findOrFail($link->tenant_id);
        $member = Member::where('tenant_id', $tenant->id)->findOrFail($link->member_id);
        abort_unless(hash_equals($link->phone_hash, hash_hmac('sha256', (string) $member->phone, config('app.key'))), 404);
        $membership = $member->memberships()->where('tenant_id', $tenant->id)->where('status', 'ACTIVE')
            ->whereDate('end_date', '>=', today())->findOrFail($link->membership_id);
        $invoice = $member->payments()->where('tenant_id', $tenant->id)->where('membership_id', $membership->id)
            ->collected()->where('amount', '>', 0)->latest('id')->first();
        $agreement = $member->agreements()->where('tenant_id', $tenant->id)->latest('id')->first();
        $settings = $tenant->settings['welcome_kit'] ?? [];
        $group = self::group($settings, $member->gender);
        $app = $settings['app_url'] ?? route('app.portal');

        return response()->view('welcome-kit', compact('member','tenant','membership','invoice','agreement','group','app'))
            ->header('Referrer-Policy','no-referrer')->header('Cache-Control','private, no-store')
            ->header('X-Robots-Tag','noindex, nofollow');
    }
}
