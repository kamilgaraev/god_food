<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/OAuth.php';
use Theobroma\Mcp\OAuth;
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
foreach(['https://client.example/callback','http://127.0.0.1:8123/callback','http://localhost:9000/callback']as$uri)check(OAuth::validRedirect($uri),'valid redirect');
foreach(['http://evil.example/cb','javascript:alert(1)','https://user:pw@example.com/cb','https://example.com/cb#fragment','//example.com/cb','http://127.0.0.1.evil.example/cb','https://example.com/cb\r\nX:test']as$uri)check(!OAuth::validRedirect($uri),'unsafe redirect');
$v=str_repeat('a',64);$c=rtrim(strtr(base64_encode(hash('sha256',$v,true)),'+/','-_'),'=');
check(OAuth::verifyPkce($v,$c),'valid PKCE');check(!OAuth::verifyPkce('short',$c),'short verifier');check(!OAuth::verifyPkce(str_repeat('b',64),$c),'wrong verifier');
echo "OAuth validation passed\n";
