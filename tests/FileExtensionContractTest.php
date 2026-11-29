<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Rule\FileExtension;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Rule\RuleFailure;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\RuleContext;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\UploadedFileInterface;

final class FileExtensionContractTest extends TestCase
{
    public function testOnlyFinalExtensionOfClientFilenameIsChecked(): void
    {
        $rule = (new RuleFactory())->createRule('file_extension("png","jpg")');
        foreach (['photo.PNG', 'photo.old.jpg', 'photo..png'] as $name) {
            self::assertTrue($rule($this->upload($name)));
        }
        foreach ([null, '', '.png', 'photo.png.exe', 'photo.png ', 'photo', "a\0.png", 'dir/a.png', 'dir\\a.jpg', "a\n.jpg"] as $name) {
            $file = $this->upload($name);
            self::assertFalse($rule($file));
            $failure = $rule->validate(FieldValue::present(FieldPath::fromString('avatar'), $file), new RuleContext());
            self::assertInstanceOf(RuleFailure::class, $failure);
            self::assertSame('validation.file_extension', $failure->violations[0]->messageId);
            self::assertSame([], $failure->violations[0]->parameters);
        }
        self::assertFalse($rule('photo.png'));
    }

    public function testFailedUploadsDoNotExposeFilenameOrReadStream(): void
    {
        $upload = $this->createMock(UploadedFileInterface::class);
        $upload->method('getError')->willReturn(UPLOAD_ERR_PARTIAL);
        $upload->expects(self::never())->method('getClientFilename');
        $upload->expects(self::never())->method('getStream');
        self::assertFalse((new FileExtension('png'))($upload));
    }

    public function testInvalidConfigurationIsRejected(): void
    {
        foreach (['', '.png', '*', 'tar.gz', 'png ', 'a/b'] as $extension) {
            try {
                new FileExtension($extension);
                self::fail('Invalid extension accepted.');
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    private function upload(?string $name): UploadedFileInterface
    {
        $file = $this->createMock(UploadedFileInterface::class);
        $file->method('getError')->willReturn(UPLOAD_ERR_OK);
        $file->method('getClientFilename')->willReturn($name);
        $file->expects(self::never())->method('getStream');
        return $file;
    }
}
