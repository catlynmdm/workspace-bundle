<?php

// Creates the "catlyn" bucket (RustFS) or container (Azurite) the storage tests write to.
// Usage: CATLYN_TEST_ASSET_STORAGE=s3|azure php tests/storage-setup.php

declare(strict_types=1);

require dirname(__DIR__, 3) . '/vendor/autoload.php';

$kind = getenv('CATLYN_TEST_ASSET_STORAGE') ?: 'local';
if ($kind === 's3') {
    $client = new Aws\S3\S3Client([
        'version' => 'latest',
        'region' => 'us-east-1',
        'endpoint' => getenv('CATLYN_TEST_S3_ENDPOINT') ?: 'http://127.0.0.1:9000',
        'use_path_style_endpoint' => true,
        'credentials' => ['key' => 'minioadmin', 'secret' => 'minioadmin'],
    ]);
    if (!$client->doesBucketExistV2('catlyn')) {
        $client->createBucket(['Bucket' => 'catlyn']);
    }
} elseif ($kind === 'azure') {
    $dsn = getenv('CATLYN_TEST_AZURE_DSN') ?: 'DefaultEndpointsProtocol=http;AccountName=devstoreaccount1;AccountKey=Eby8vdM02xNOcqFlqUwJPLlmEtlCDXJ1OUzFT50uSRZ6IFsuFq2UVErCz4I6tq/K1SZFPTOtr/KBHBeksoGMGw==;BlobEndpoint=http://127.0.0.1:10000/devstoreaccount1;';
    AzureOss\Storage\Blob\BlobServiceClient::fromConnectionString($dsn)->getContainerClient('catlyn')->createIfNotExists();
}
echo "storage ready: $kind\n";
