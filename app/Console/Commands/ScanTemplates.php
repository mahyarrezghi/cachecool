<?php

namespace App\Console\Commands;

use App\Services\Sites\StaticPageCache;
use App\Services\Templates\TemplateRepository;
use Illuminate\Console\Command;

class ScanTemplates extends Command
{
    protected $signature = 'templates:scan';

    protected $description = 'Rebuild cached template field maps and list detected pages';

    public function handle(TemplateRepository $templates, StaticPageCache $staticCache): int
    {
        $templates->invalidate();
        $staticCache->forgetAll();
        $all = $templates->all();

        if ($all === []) {
            $this->components->warn('No templates found in '.$templates->basePath());

            return self::SUCCESS;
        }

        foreach ($all as $slug => $template) {
            $this->components->info($slug.' — '.$template['name'].' ('.count($template['pages']).' pages)');

            foreach ($template['pages'] as $page) {
                $fields = count($templates->schema($slug, $page['file'])['fields']);
                $this->line('  '.str_pad($page['path'], 28).' '.$page['file'].' — '.$fields.' fields');
            }
        }

        return self::SUCCESS;
    }
}
