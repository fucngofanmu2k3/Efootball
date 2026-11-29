<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root=dirname(__DIR__);
$files=glob($root.'/*.php');
foreach (['api','lib','js'] as $dir) $files=array_merge($files,glob($root.'/'.$dir.'/*.php'),glob($root.'/'.$dir.'/*.js'));
$files=array_merge($files,glob($root.'/*.html'));
$issues=[];
$pattern='/[ĂăÂâĐđÊêÔôƠơƯưẠ-ỹÀÁÃÈÉÌÍÒÓÕÙÚÝàáãèéìíòóõùúý]/u';
foreach ($files as $file) {
    $source=file_get_contents($file);
    if (str_ends_with($file,'.php')) {
        $visible='';
        foreach (token_get_all($source) as $token) {
            if (is_array($token) && in_array($token[0],[T_CONSTANT_ENCAPSED_STRING,T_ENCAPSED_AND_WHITESPACE,T_INLINE_HTML],true)) $visible.=$token[1]."\n";
        }
    } else $visible=$source;
    $visible=preg_replace('/<!--.*?-->|\/\*.*?\*\/|^[ \t]*\/\/[^\r\n]*/sm','',$visible);
    if (preg_match_all($pattern,$visible,$matches)) $issues[]=basename($file).': '.implode('',array_unique($matches[0]));
    if (preg_match('/<html\b/i',$source) && !preg_match('/<html\b[^>]*lang="en"/i',$source)) $issues[]=basename($file).': missing English document language';
}
if ($issues) { fwrite(STDERR,implode("\n",$issues)."\n"); exit(1); }
echo 'PASS: '.count($files)." production files contain no Vietnamese interface text; documents declare English.\n";
