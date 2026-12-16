<?php

declare(strict_types=1);

namespace MageSuite\ProductSymbols\Test\Integration\Controller\Adminhtml\Symbol;

#[\Magento\TestFramework\Fixture\AppArea('adminhtml')]
class UploadTest extends \Magento\TestFramework\TestCase\AbstractBackendController
{
    protected const TMP_FILES_DIRECTORY = __DIR__ . '/../../../_files/tmp/';

    protected $uri = 'backend/symbol/symbol/upload'; // phpcs:ignore
    protected $resource = \MageSuite\ProductSymbols\Controller\Adminhtml\Symbol\Upload::ADMIN_RESOURCE; // phpcs:ignore

    protected ?\Magento\Framework\Filesystem\Directory\ReadInterface $mediaDirectory = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mediaDirectory = $this->_objectManager->get(\Magento\Framework\Filesystem::class)->getDirectoryRead(\Magento\Framework\App\Filesystem\DirectoryList::MEDIA);
    }

    #[\Magento\TestFramework\Fixture\DbIsolation(false)]
    #[\Magento\TestFramework\Fixture\DataFixture('MageSuite_ProductSymbols::Test/Integration/_files/symbol_image.php')]
    public function testUploadActionWithCorrectData(): void
    {
        $response = $this->dispatchUpload('magento_image.jpg', self::TMP_FILES_DIRECTORY . 'magento_image.jpg');

        $this->assertArrayHasKey('name', $response);
        $this->assertTrue($this->mediaDirectory->isFile(sprintf('symbol/%s', $response['name'])));
    }

    #[\Magento\TestFramework\Fixture\DbIsolation(false)]
    #[\Magento\TestFramework\Fixture\DataFixture('MageSuite_ProductSymbols::Test/Integration/_files/symbol_image.php')]
    public function testUploadActionWithWrongData(): void
    {
        $response = $this->dispatchUpload('magento_image.jpg', self::TMP_FILES_DIRECTORY . 'missing_magento_image.jpg');

        $this->assertFalse($response);
    }

    #[\Magento\TestFramework\Fixture\DbIsolation(false)]
    #[\Magento\TestFramework\Fixture\DataFixture('MageSuite_ProductSymbols::Test/Integration/_files/symbol_image.php')]
    public function testUploadActionRejectsFileWithDisallowedExtension(): void
    {
        $response = $this->dispatchUpload('magento_image.php', self::TMP_FILES_DIRECTORY . 'magento_image.jpg');

        $this->assertFalse($response);
        $this->assertFalse($this->mediaDirectory->isExist('symbol/magento_image.php'));
    }

    protected function dispatchUpload(string $fileName, string $tmpName): array|false
    {
        $this->getRequest()->setFiles(new \Laminas\Stdlib\Parameters([
            'symbol_icon' => [
                'name' => $fileName,
                'type' => 'image/jpg',
                'tmp_name' => $tmpName,
                'error' => 0,
                'size' => 13864,
            ],
        ]));
        $this->dispatch($this->uri);

        return $this->_objectManager->get(\Magento\Framework\Serialize\SerializerInterface::class)->unserialize($this->getResponse()->getBody());
    }
}
