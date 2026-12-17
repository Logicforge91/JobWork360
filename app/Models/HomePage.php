<?php

namespace App\Models;

final class HomePage
{
    public function __construct(private MarketingContent $content) {}

    public function content(): array
    {
        return [
            'steps' => $this->content->steps(),
            'faqs' => $this->content->faqs(),
            'calculator' => $this->content->calculator(),
        ];
    }
}
