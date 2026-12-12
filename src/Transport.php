<?php

declare(strict_types=1);

namespace TourerTravel\Partner;

interface Transport
{
    /**
     * @param array<string,string> $headers
     * @return array{status:int,headers:array<string,string>,body:string}
     * @throws TransportException
     */
    public function send(string $method, string $url, array $headers, ?string $body, int $timeout): array;
}
