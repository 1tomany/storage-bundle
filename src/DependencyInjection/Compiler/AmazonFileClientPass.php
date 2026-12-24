<?php

namespace OneToMany\StorageBundle\DependencyInjection\Compiler;

use Aws\S3\S3ClientInterface;
use OneToMany\StorageBundle\Bridge\Amazon\FileClient;
use OneToMany\StorageBundle\Exception\InvalidArgumentException;
use OneToMany\StorageBundle\Exception\RuntimeException;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

use function interface_exists;
use function is_a;
use function sprintf;

class AmazonFileClientPass implements CompilerPassInterface
{
    /**
     * @see Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface
     *
     * @throws RuntimeException when the AWS SDK is required but not found
     * @throws InvalidArgumentException when the $s3Client argument is not a service reference
     * @throws InvalidArgumentException when the $s3Client argument does not reference a class
     * @throws InvalidArgumentException when the $s3Client argument is not an instance of {@see Aws\S3\S3ClientInterface}
     */
    #[\Override]
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(FileClient::class)) {
            return;
        }

        if (!interface_exists(S3ClientInterface::class, true)) {
            throw new RuntimeException(sprintf('The AWS SDK is required to use "%s" but was not found. Try running "composer require aws/aws-sdk-php-symfony" to install it.', FileClient::class));
        }

        $s3ClientArg = $container->getDefinition(FileClient::class)->getArgument('$s3Client');

        if (!$s3ClientArg instanceof Reference) {
            throw new InvalidArgumentException(sprintf('The "$s3Client" argument required by "%s::__construct()" is expected to be a reference to a service.', FileClient::class));
        }

        $s3ClientArgClass = $container->getDefinition($s3ClientArg->__toString())->getClass();

        if (null === $s3ClientArgClass) {
            throw new InvalidArgumentException(sprintf('The "$s3Client" argument required by "%s::__construct()" must reference a class.', FileClient::class));
        }

        if (!is_a($s3ClientArgClass, S3ClientInterface::class, true)) {
            throw new InvalidArgumentException(sprintf('The "$s3Client" argument required by "%s::__construct()" must be an instance of "%s", "%s" provided.', FileClient::class, S3ClientInterface::class, $s3ClientArgClass));
        }
    }
}
