<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Rule\FileSize;
use Componenta\Validation\Rule\MimeType;
use Componenta\Validation\Rule\UploadedFile;
use Componenta\Validation\RuleContext;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\UploadedFileInterface;

final class UploadStatusContractTest extends TestCase
{
    public function testNonUploadsPreserveTheFieldPathAndRuleSpecificTypeMessage(): void
    {
        $path = FieldPath::fromString('profile.photo');
        $field = FieldValue::present($path, null);
        $detector = $this->createStub(MimeTypeDetectorInterface::class);

        foreach ([
            [new UploadedFile(), UploadedFile::NOT_UPLOADED_FILE_MESSAGE_ID],
            [new FileSize(100), FileSize::NOT_UPLOADED_FILE_MESSAGE_ID],
            [new MimeType($detector, ['image/png']), MimeType::NOT_UPLOADED_FILE_MESSAGE_ID],
        ] as [$rule, $id]) {
            self::assertFalse($rule(null));
            $result = $rule->validate($field, new RuleContext());
            self::assertInstanceOf(Violations::class, $result);
            self::assertCount(1, $result);
            self::assertSame($path, $result->items[0]->path);
            self::assertSame($id, $result->items[0]->messageId);
            self::assertSame(['type' => 'null'], $result->items[0]->parameters);
        }
    }

    #[DataProvider('failedStatuses')]
    public function testFailedUploadsAreObservedOnceAndNeverRead(int $status): void
    {
        $detector = $this->createMock(MimeTypeDetectorInterface::class);
        $detector->expects(self::never())->method('detectMimeType');

        foreach ([
            [new UploadedFile(), UploadedFile::UPLOAD_ERROR_MESSAGE_ID],
            [new FileSize(100), UploadedFile::UPLOAD_ERROR_MESSAGE_ID],
            [new MimeType($detector, ['image/png']), MimeType::UPLOAD_ERROR_MESSAGE_ID],
        ] as [$rule, $id]) {
            $upload = $this->createMock(UploadedFileInterface::class);
            $upload->expects(self::once())->method('getError')->willReturn($status);
            $upload->expects(self::never())->method('getStream');
            $upload->expects(self::never())->method('getSize');
            $upload->expects(self::never())->method('getClientMediaType');

            $result = $rule->validate(
                FieldValue::present(FieldPath::fromString('upload'), $upload),
                new RuleContext(),
            );
            self::assertInstanceOf(Violations::class, $result);
            self::assertCount(1, $result);
            self::assertSame('upload', $result->items[0]->path->value);
            self::assertSame($id, $result->items[0]->messageId);
            self::assertSame(['code' => $status], $result->items[0]->parameters);

            $predicateUpload = $this->createMock(UploadedFileInterface::class);
            $predicateUpload->expects(self::once())->method('getError')->willReturn($status);
            $predicateUpload->expects(self::never())->method('getStream');
            $predicateUpload->expects(self::never())->method('getSize');
            self::assertFalse($rule($predicateUpload));
        }
    }

    public static function failedStatuses(): iterable
    {
        yield 'php size limit' => [UPLOAD_ERR_INI_SIZE];
        yield 'form size limit' => [UPLOAD_ERR_FORM_SIZE];
        yield 'partial' => [UPLOAD_ERR_PARTIAL];
        yield 'missing file' => [UPLOAD_ERR_NO_FILE];
        yield 'missing temporary directory' => [UPLOAD_ERR_NO_TMP_DIR];
        yield 'write failed' => [UPLOAD_ERR_CANT_WRITE];
        yield 'extension stopped upload' => [UPLOAD_ERR_EXTENSION];
    }
}
