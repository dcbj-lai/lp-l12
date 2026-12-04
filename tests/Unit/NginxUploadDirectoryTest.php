<?php

use App\Support\NginxUploadDirectory;

beforeEach(function () {
    $this->uploadParent = sys_get_temp_dir().'/lp-upload-guard-'.bin2hex(random_bytes(8));
    mkdir($this->uploadParent, 0700);
    $this->uploadDirectory = $this->uploadParent.'/buffer';
});

afterEach(function () {
    if (is_link($this->uploadDirectory) || is_file($this->uploadDirectory)) {
        unlink($this->uploadDirectory);
    } elseif (is_dir($this->uploadDirectory)) {
        foreach (glob($this->uploadDirectory.'/*') as $file) {
            unlink($file);
        }
        rmdir($this->uploadDirectory);
    }
    rmdir($this->uploadParent);
});

it('restores a missing upload directory and recreates it if removed again', function () {
    expect(NginxUploadDirectory::ensure($this->uploadDirectory))->toBeTrue();
    expect(fileperms($this->uploadDirectory) & 0777)->toBe(0700);
    rmdir($this->uploadDirectory);
    expect(NginxUploadDirectory::ensure($this->uploadDirectory))->toBeTrue();
});

it('preserves existing upload files and directory permissions', function () {
    mkdir($this->uploadDirectory, 0750);
    file_put_contents($this->uploadDirectory.'/existing-upload', 'retained');
    $permissions = fileperms($this->uploadDirectory) & 0777;
    expect(NginxUploadDirectory::ensure($this->uploadDirectory))->toBeTrue();
    expect(file_get_contents($this->uploadDirectory.'/existing-upload'))->toBe('retained');
    expect(fileperms($this->uploadDirectory) & 0777)->toBe($permissions);
});

it('does not replace an unexpected file or follow a symbolic link', function () {
    file_put_contents($this->uploadDirectory, 'keep');
    expect(NginxUploadDirectory::ensure($this->uploadDirectory))->toBeFalse();
    expect(file_get_contents($this->uploadDirectory))->toBe('keep');
    unlink($this->uploadDirectory);
    symlink($this->uploadParent, $this->uploadDirectory);
    expect(NginxUploadDirectory::ensure($this->uploadDirectory))->toBeFalse();
    expect(is_link($this->uploadDirectory))->toBeTrue();
});
