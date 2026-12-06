<?php
declare(strict_types=1);

namespace App\Core;

final class View
{
    public static function partial(string $view, array $data = []): string
    {
        $file = ROOT . '/views/' . $view . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException("View not found: $view");
        }
        extract($data, EXTR_SKIP);
        ob_start();
        include $file;
        return (string) ob_get_clean();
    }

    public static function render(string $view, array $data = [], string $layout = 'layout/main'): string
    {
        $content = self::partial($view, $data);
        if ($layout === '') {
            return $content;
        }
        return self::partial($layout, array_merge($data, ['content' => $content]));
    }
}
