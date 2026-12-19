<?php

namespace App;

use Dgtlss\Atlas\Contracts\AtlasPresenter;
use Dgtlss\Atlas\Support\AtlasContext;

final class GuidePresenter implements AtlasPresenter
{
    public function toMarkdown(AtlasContext $context): string
    {
        return "# Custom guide\n\nPresented for ".$context->url();
    }

    public function toJson(AtlasContext $context): array
    {
        return ['title' => 'Custom guide', 'content' => $this->toMarkdown($context)];
    }
}
