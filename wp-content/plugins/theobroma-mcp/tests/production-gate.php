<?php
declare(strict_types=1);
$mode=$argv[1]??'';putenv('THEOBROMA_ENVIRONMENT='.(str_contains($mode,'wrong-env')?'staging':'production'));
if(str_contains($mode,'dev-constant'))define('THEOBROMA_MCP_DEV',true);
if(str_contains($mode,'live'))define('THEOBROMA_MCP_LIVE',true);
function get_option($k,$d=false){return in_array($k,['theobroma_mcp_enabled','theobroma_mcp_sandbox'],true);}
function home_url($path='/'){global$mode;return 'https://'.(str_contains($mode,'wrong-host')?'other.example':'theobroma.one').$path;}
require __DIR__.'/../src/Auth.php';require __DIR__.'/../src/Sandbox.php';
$expected=in_array($mode,['live','live-dev-constant'],true);if(\Theobroma\Mcp\Auth::enabled()!==$expected)throw new RuntimeException('Production enable gate: '.$mode);
if(\Theobroma\Mcp\Sandbox::enabled())throw new RuntimeException('Sandbox activated on production');
echo 'PASS production gate '.$mode."\n";
