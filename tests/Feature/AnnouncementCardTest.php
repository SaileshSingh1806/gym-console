<?php

namespace Tests\Feature;

use Tests\TestCase;

class AnnouncementCardTest extends TestCase
{
    public function test_preview_and_inbox_preserve_offer_format_and_escape_text(): void
    {
        $message = "1 Male + 1 Female\n\nValid until 31 December\nT&C Apply. <script>alert(1)</script>";
        $data = ['gymName'=>'ARMOUR', 'announcement'=>null, 'live'=>true];
        $preview = view('app.alerts.card', $data)->render();
        $this->assertStringContainsString('x-text="body.trim()', $preview);
        $this->assertStringContainsString('x-if="image"', $preview);

        $data['live'] = false;
        $data['announcement'] = (object) ['title'=>'Couple Offer – ₹15,000', 'body'=>$message];
        $data['attachment'] = 'gym-announcements/offer.jpg';
        $inbox = view('app.alerts.card', $data)->render();
        foreach ([$preview, $inbox] as $html) {
            $this->assertStringContainsString('white-space: pre-wrap', $html);
            $this->assertStringContainsString('class="announcement-message"', $html);
        }
        $this->assertStringContainsString(e($message), $inbox);
        $this->assertStringNotContainsString('<script>', $inbox);
        $this->assertStringContainsString('Couple Offer – ₹15,000', $inbox);
        $this->assertStringContainsString('storage/gym-announcements/offer.jpg', $inbox);
        $this->assertStringNotContainsString('x-text=', $inbox);
    }
}
