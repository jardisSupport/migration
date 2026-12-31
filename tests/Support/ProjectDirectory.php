<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Tests\Support;

/** A throwaway project directory on disk. */
final class ProjectDirectory
{
    public readonly string $root;

    /** The glob characters in the name prove that no path is used as a pattern. */
    public function __construct()
    {
        $this->root = sys_get_temp_dir() . '/migration-[x]*?{a,b}-' . bin2hex(random_bytes(6));
        mkdir($this->root);
    }

    public function write(string $relative, string $content): void
    {
        $this->directory(dirname($relative));
        file_put_contents($this->root . '/' . $relative, $content);
    }

    public function directory(string $relative): void
    {
        if (!is_dir($this->root . '/' . $relative)) {
            mkdir($this->root . '/' . $relative, 0777, true);
        }
    }

    public function link(string $target, string $relative): void
    {
        $this->directory(dirname($relative));
        symlink($target, $this->root . '/' . $relative);
    }

    public function remove(): void
    {
        $this->removePath($this->root);
    }

    private function removePath(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            unlink($path);

            return;
        }
        chmod($path, 0777);
        foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $entry) {
            $this->removePath($path . '/' . $entry);
        }
        rmdir($path);
    }
}
