<?php

namespace Tests\Feature;

use Tests\TestCase;

class YoutubeToolsPageTest extends TestCase
{
    public function test_youtube_tools_page_requires_authentication(): void
    {
        $this->get('/admin/youtube-tools')->assertRedirect();
    }
}
