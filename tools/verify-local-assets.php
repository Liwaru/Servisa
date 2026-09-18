<?php
// No DB access. Check every asset under known public asset directories, excluding user uploads.
if(PHP_SAPI!=='cli'||($argv[1]??'')!=='--run')exit("Usage: php tools/verify-local-assets.php --run\n");
$public=realpath(__DIR__.'/../public');$paths=[];
foreach(['images','css','js','vendor','build','icons']as$dir){
    if(!is_dir($public.'/'.$dir))continue;
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($public.'/'.$dir,FilesystemIterator::SKIP_DOTS));
    foreach($it as$file)if($file->isFile()&&!$file->isLink()&&preg_match('/\.(css|js|mjs|svg|png|jpg|jpeg|webp|ico|json|woff2?|ttf)$/i',$file->getFilename()))$paths[]='/'.str_replace('\\','/',substr($file->getPathname(),strlen($public)+1));
}
$failures=[];
foreach($paths as$path){$c=curl_init('http://web'.$path);curl_setopt_array($c,[CURLOPT_NOBODY=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>30]);curl_exec($c);$code=curl_getinfo($c,CURLINFO_RESPONSE_CODE);curl_close($c);if($code!==200)$failures[]=['path'=>$path,'status'=>$code];}
echo json_encode(['local_assets_checked'=>count($paths),'failures'=>$failures,'excludes'=>'user-upload storage']).PHP_EOL;
if($failures)exit(1);
