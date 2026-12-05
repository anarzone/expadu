<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

class LandingController extends Controller
{
    /**
     * The Composer landing: one evening in Cologne told around the assistant.
     * Its phone screens are real captures of the iPhone app (static files),
     * so the page never depends on live database contents.
     */
    public function __invoke(): View
    {
        return view('marketing.landing', [
            'faqs' => $this->faqs(),
        ]);
    }

    /**
     * Rendered as the "Questions" band and as FAQPage structured data,
     * so the markup and the schema always match.
     *
     * @return array<int, array{q: string, a: string}>
     */
    private function faqs(): array
    {
        return [
            ['q' => 'When can I get it?', 'a' => 'The beta opens on TestFlight. Join the list and we email your invite when it does.'],
            ['q' => 'Is it only for iPhone?', 'a' => 'For now, yes. Expadu is made for iPhone, where your ride can sit on the lock screen and Composer is one tap away.'],
            ['q' => 'Do I need to speak German?', 'a' => 'No. Expadu speaks English, and tells you what each German letter and step means before you’re at the counter.'],
            ['q' => 'Which cities?', 'a' => 'Cologne first, with trams, buses and trains across the VRS area.'],
            ['q' => 'Is Composer an AI?', 'a' => 'Yes. Composer is an AI assistant. It looks things up, suggests and explains; your record and your day change only when you say yes.'],
            ['q' => 'What happens to my data?', 'a' => 'It is never sold, and you can download it or delete your account at any time. What it learns about you is kept for 90 days, all of it on one page. What you type to Composer goes to our AI provider so it can answer.'],
        ];
    }
}
