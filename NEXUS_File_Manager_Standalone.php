<?php
declare(strict_types=1);
session_start();

/*
 * NEXUS Central File Manager — single-file PHP application
 * Install in a private directory under your hosting account.
 * Scope is the detected account home (or NEXUS_ROOT if explicitly configured).
 * Requires PHP 8.0+; hosting permissions and open_basedir still apply.
 */
const NEXUS_PASSWORD_HASH = '$2y$12$aLFZoQ8yYR4lJJJUbnW5cuo15CKbOaBMcwocrBIu50fR8BLaInp26';
const NEXUS_ROOT = ''; // Optional absolute account-home path. Leave blank for auto-detection.
const MAX_EDIT_BYTES = 2 * 1024 * 1024;

function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function account_root(): string {
    if (NEXUS_ROOT !== '') {
        $r = realpath(NEXUS_ROOT);
        if ($r !== false && is_dir($r)) return $r;
    }
    $home = getenv('HOME');
    if (is_string($home) && $home !== '' && is_dir($home)) return realpath($home) ?: dirname(__DIR__);
    $p = realpath(__DIR__);
    for ($i=0; $i<8 && $p; $i++) {
        if (is_dir($p.'/domains') || is_dir($p.'/public_html') || is_dir($p.'/www') || is_dir($p.'/mail')) return $p;
        $n = dirname($p); if ($n === $p) break; $p = $n;
    }
    return realpath(dirname(__DIR__)) ?: __DIR__;
}
$ROOT = account_root();
function inside(string $p): bool { global $ROOT; return $p === $ROOT || str_starts_with($p, $ROOT . DIRECTORY_SEPARATOR); }
function resolve_rel(string $rel, bool $mustExist=true): string {
    global $ROOT;
    $rel = str_replace('\\','/',$rel);
    if (str_contains($rel, "\0") || preg_match('~(^|/)\.\.(/|$)~', $rel) || str_starts_with($rel,'/')) throw new RuntimeException('Invalid path.');
    $candidate = $ROOT . ($rel === '' ? '' : DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel));
    if ($mustExist) {
        $real = realpath($candidate);
        if ($real === false || !inside($real)) throw new RuntimeException('Path does not exist or is outside the account scope.');
        if (is_link($candidate)) throw new RuntimeException('Symbolic links are not followed.');
        return $real;
    }
    $parent = realpath(dirname($candidate));
    if ($parent === false || !inside($parent)) throw new RuntimeException('Invalid destination folder.');
    if (file_exists($candidate) || is_link($candidate)) throw new RuntimeException('Destination already exists.');
    return $parent . DIRECTORY_SEPARATOR . basename($candidate);
}
function rel(string $p): string { global $ROOT; return ltrim(str_replace(DIRECTORY_SEPARATOR,'/',substr($p,strlen($ROOT))),'/'); }
function safe_name(string $n): string {
    $n=trim($n);
    if ($n==='' || $n==='.' || $n==='..' || str_contains($n,'/') || str_contains($n,'\\') || str_contains($n,"\0")) throw new RuntimeException('Invalid name.');
    return $n;
}
function csrf(): string { if (empty($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function fmt_size(int $n): string { $u=['B','KB','MB','GB','TB']; $i=0; $v=(float)$n; while($v>=1024 && $i<count($u)-1){$v/=1024;$i++;} return ($i?number_format($v,1):$n).' '.$u[$i]; }
function remove_item(string $p): void {
    if (is_link($p) || is_file($p)) { if(!unlink($p)) throw new RuntimeException('Delete failed.'); return; }
    if (!is_dir($p)) throw new RuntimeException('Item not found.');
    foreach(scandir($p) ?: [] as $x) if($x!=='.'&&$x!=='..') remove_item($p.'/'.$x);
    if(!rmdir($p)) throw new RuntimeException('Could not remove folder.');
}
function copy_item(string $src,string $dst): void {
    if(is_link($src)) throw new RuntimeException('Symbolic links are not copied.');
    if(is_file($src)){if(!copy($src,$dst))throw new RuntimeException('Copy failed.');return;}
    if(!mkdir($dst,0755))throw new RuntimeException('Could not create destination folder.');
    foreach(scandir($src) ?: [] as $x)if($x!=='.'&&$x!=='..')copy_item($src.'/'.$x,$dst.'/'.$x);
}
function flash(string $type,string $msg): void { $_SESSION['flash']=['type'=>$type,'msg'=>$msg]; }
function post_token(): void { if(!hash_equals(csrf(),(string)($_POST['csrf']??''))) throw new RuntimeException('Session token invalid. Refresh and retry.'); }

if (isset($_GET['logout'])) { $_SESSION=[]; session_destroy(); header('Location: '.strtok($_SERVER['REQUEST_URI'],'?')); exit; }
if (isset($_POST['login'])) {
    if(password_verify((string)($_POST['password']??''),NEXUS_PASSWORD_HASH)){session_regenerate_id(true);$_SESSION['auth']=true;csrf();header('Location: '.strtok($_SERVER['REQUEST_URI'],'?'));exit;}
    $loginError='Incorrect password.';
}
$auth=!empty($_SESSION['auth']);
if($auth && isset($_GET['download'])){
    try {
        $f=resolve_rel((string)$_GET['download']);
        if(!is_file($f) || !is_readable($f)) throw new RuntimeException('File is not readable.');
        header('Content-Type: application/octet-stream');
        header('Content-Length: '.(string)filesize($f));
        header('Content-Disposition: attachment; filename*=UTF-8\'\''.rawurlencode(basename($f)));
        readfile($f); exit;
    } catch(Throwable $e) { http_response_code(400); exit(h($e->getMessage())); }
}
if(!$auth){
?><!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>NEXUS Login</title>
<style>*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;background:#0b1220;color:#eaf0fa;font:15px Inter,system-ui}.login{width:min(390px,92vw);background:#111c2e;border:1px solid #263b59;border-radius:20px;padding:30px;box-shadow:0 24px 80px #0008}.logo{font-size:22px;font-weight:800;letter-spacing:1.5px}.logo b{color:#60a5fa}p{color:#9eacc2}input,button{width:100%;padding:13px;border-radius:10px;border:1px solid #33445e;background:#0b1525;color:white;font:inherit;margin-top:12px}button{background:#2563eb;border:0;font-weight:700;cursor:pointer}.err{color:#ff9da7}</style><div class="login"><div class="logo">NEXUS <b>FILE MANAGER</b></div><p>Private hosting account administration</p><?php if(!empty($loginError))echo '<p class="err">'.h($loginError).'</p>';?><form method="post"><input type="password" name="password" placeholder="Admin password" required autofocus><button name="login" value="1">Sign in</button></form></div></html><?php exit;
}

$csrf=csrf(); $err=''; $ok='';
if(isset($_SESSION['flash'])){$f=$_SESSION['flash'];unset($_SESSION['flash']);if($f['type']==='ok')$ok=$f['msg'];else $err=$f['msg'];}
$dir=(string)($_GET['dir']??'');
try{$current=resolve_rel($dir);if(!is_dir($current))$current=dirname($current);}catch(Throwable $e){$current=$ROOT;$dir='';}
if($_SERVER['REQUEST_METHOD']==='POST' && !isset($_POST['login'])){
 try{
  post_token();$act=(string)($_POST['action']??'');$base=resolve_rel((string)($_POST['dir']??$dir));
  $itemRel=(string)($_POST['item']??'');$item=$itemRel!==''?resolve_rel($itemRel):$base;
  switch($act){
   case 'mkdir':
    $n=safe_name((string)($_POST['name']??''));
    $d=resolve_rel(rel($base).'/'.$n,false);
    if(!mkdir($d,0755)) throw new RuntimeException('Folder creation failed.');
    $ok='Folder created.';
    break;
   case 'newfile':
    $n=safe_name((string)($_POST['name']??''));
    $d=resolve_rel(rel($base).'/'.$n,false);
    if(file_put_contents($d,'')===false) throw new RuntimeException('File creation failed.');
    $ok='File created.';
    break;
   case 'upload':
    if(empty($_FILES['files'])) throw new RuntimeException('Choose file(s).');
    $count=0;
    foreach($_FILES['files']['name'] as $i=>$nm){
     if(($_FILES['files']['error'][$i]??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK) continue;
     $n=safe_name(basename((string)$nm));
     $d=resolve_rel(rel($base).'/'.$n,false);
     if(!move_uploaded_file($_FILES['files']['tmp_name'][$i],$d)) throw new RuntimeException('Upload failed: '.$n);
     $count++;
    }
    $ok="$count file(s) uploaded.";
    break;
   case 'save':
    if(!is_file($item)||filesize($item)>MAX_EDIT_BYTES) throw new RuntimeException('File too large or not editable.');
    if(file_put_contents($item,(string)($_POST['content']??''),LOCK_EX)===false) throw new RuntimeException('Save failed.');
    $ok='File saved.';
    break;
   case 'rename':
    $n=safe_name((string)($_POST['name']??''));
    $d=resolve_rel(rel(dirname($item)).'/'.$n,false);
    if(!rename($item,$d)) throw new RuntimeException('Rename failed.');
    $ok='Renamed.';
    break;
   case 'copy':
   case 'move':
    $destRel=trim(str_replace('\\','/',(string)($_POST['destination']??'')),'/');
    $destDir=resolve_rel($destRel);
    if(!is_dir($destDir)) throw new RuntimeException('Destination must be a folder.');
    $newName=safe_name((string)($_POST['newname']??basename($item)));
    $target=$destDir.DIRECTORY_SEPARATOR.$newName;
    if(file_exists($target)||is_link($target)) throw new RuntimeException('A file or folder with that name already exists.');
    if($act==='copy') copy_item($item,$target);
    else if(!rename($item,$target)) throw new RuntimeException('Move failed.');
    $ok=$act==='copy'?'Copied to destination.':'Moved to destination.';
    break;
   case 'delete':
    remove_item($item);
    $ok='Deleted.';
    break;
   case 'zip':
    if(!class_exists('ZipArchive')) throw new RuntimeException('ZipArchive extension unavailable.');
    $n=safe_name((string)($_POST['name']??(basename($item).'.zip')));
    if(strtolower(pathinfo($n,PATHINFO_EXTENSION))!=='zip') $n.='.zip';
    $zpath=resolve_rel(rel($base).'/'.$n,false);
    $z=new ZipArchive();
    if($z->open($zpath,ZipArchive::CREATE)!==true) throw new RuntimeException('ZIP create failed.');
    if(is_dir($item)){
     $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($item,FilesystemIterator::SKIP_DOTS));
     foreach($it as $f) if($f->isFile()&&!$f->isLink()) $z->addFile($f->getPathname(),substr($f->getPathname(),strlen($item)+1));
    } else $z->addFile($item,basename($item));
    $z->close();
    $ok='ZIP created.';
    break;
   case 'unzip':
    if(!class_exists('ZipArchive')) throw new RuntimeException('ZipArchive extension unavailable.');
    $z=new ZipArchive();
    if($z->open($item)!==true) throw new RuntimeException('Cannot open ZIP.');
    for($i=0;$i<$z->numFiles;$i++){
     $nm=str_replace('\\','/',$z->getNameIndex($i));
     if(str_starts_with($nm,'/')||preg_match('~(^|/)\.\.(/|$)~',$nm)){
      $z->close();
      throw new RuntimeException('Unsafe ZIP entry.');
     }
    }
    if(!$z->extractTo($base)){ $z->close(); throw new RuntimeException('Archive extraction failed.'); }
    $z->close();
    $ok='Archive extracted.';
    break;
   case 'chmod':
    $m=(string)($_POST['mode']??'');
    if(!preg_match('/^[0-7]{3,4}$/',$m)||!chmod($item,octdec($m))) throw new RuntimeException('CHMOD failed.');
    $ok='Permissions updated.';
    break;
   default:
    throw new RuntimeException('Unknown action.');
  }
 }catch(Throwable $e){$err=$e->getMessage();}
}
$dir=(string)($_GET['dir']??$dir);try{$current=resolve_rel($dir);if(!is_dir($current))$current=$ROOT;}catch(Throwable $e){$current=$ROOT;$dir='';}
$entries=[];foreach(scandir($current)?:[] as $n){if($n==='.'||$n==='..')continue;$p=$current.'/'.$n;if(is_link($p))continue;$entries[]=['name'=>$n,'path'=>rel($p),'dir'=>is_dir($p),'size'=>is_file($p)?filesize($p):0,'perm'=>substr(sprintf('%04o',fileperms($p)&0777),-4),'mtime'=>filemtime($p)];}
usort($entries,fn($a,$b)=>($b['dir']<=>$a['dir'])?:strnatcasecmp($a['name'],$b['name']));
$edit='';if(isset($_GET['edit'])){try{$ep=resolve_rel((string)$_GET['edit']);if(is_file($ep)&&filesize($ep)<=MAX_EDIT_BYTES)$edit=file_get_contents($ep)?:'';}catch(Throwable $e){$err=$e->getMessage();}}
$allFiles=count(array_filter($entries,fn($x)=>!$x['dir']));$allDirs=count(array_filter($entries,fn($x)=>$x['dir']));
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>NEXUS File Manager</title>
<style>
:root{--bg:#0b1220;--panel:#111c2e;--panel2:#16243a;--line:#263a55;--muted:#92a3ba;--txt:#e7edf7;--blue:#3b82f6;--green:#20c997}*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--txt);font:14px Inter,system-ui,-apple-system,Segoe UI,sans-serif}a{color:inherit;text-decoration:none}button,input,select,textarea{font:inherit}.app{max-width:1600px;margin:auto;padding:22px}.header{display:flex;align-items:center;justify-content:space-between;padding:18px 22px;background:var(--panel);border:1px solid var(--line);border-radius:16px}.brand{font-size:21px;font-weight:850;letter-spacing:1px}.brand span{color:#60a5fa}.headright{display:flex;align-items:center;gap:16px;color:#aebbd0}.layout{display:grid;grid-template-columns:230px 1fr;gap:18px;margin-top:18px}.side,.main,.stat,.editor{background:var(--panel);border:1px solid var(--line);border-radius:15px}.side{padding:16px;height:max-content}.side h4{color:var(--muted);font-size:11px;letter-spacing:1.3px;margin:10px 8px}.nav{display:block;padding:10px 12px;border-radius:9px;color:#c4d0e1;margin:3px 0}.nav:hover,.nav.active{background:#1d3557;color:white}.main{padding:20px;min-width:0}.stats{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-bottom:18px}.stat{padding:16px;background:var(--panel2)}.stat small{color:var(--muted)}.stat strong{display:block;font-size:26px;margin-top:6px}.toolbar{display:flex;flex-wrap:wrap;gap:8px;margin:14px 0}.btn{border:0;background:#263b59;color:#eaf2ff;border-radius:8px;padding:9px 12px;cursor:pointer}.btn.primary{background:#2563eb}.btn.danger{background:#a83243}.btn:hover{filter:brightness(1.15)}input,select,textarea{background:#0b1525;border:1px solid #344761;color:#eaf2ff;border-radius:8px;padding:9px}.search{width:min(340px,100%)}.path{color:#9eafc5;overflow-wrap:anywhere;margin:10px 0}.notice{padding:11px 13px;border-radius:9px;margin:10px 0;background:#123b32;color:#a4f2d2}.error{background:#49232b;color:#ffc0c7}.tablewrap{overflow:auto;border:1px solid var(--line);border-radius:12px}.filetable{width:100%;border-collapse:collapse;min-width:800px}.filetable th{text-align:left;color:#9aabc2;font-size:11px;text-transform:uppercase;letter-spacing:.8px;background:#142239;padding:13px}.filetable td{padding:12px 13px;border-top:1px solid #24364f}.filetable tr:hover td{background:#15263e}.filetitle{font-weight:650}.sub{color:#91a3ba;font-size:12px;margin-top:3px}.actions{display:flex;gap:5px;flex-wrap:wrap}.mini{padding:6px 8px;font-size:12px}.pill{font-size:11px;padding:4px 7px;border-radius:20px;background:#203a5e;color:#bcd7ff}.editor{padding:16px;margin-top:16px}.editor textarea{width:100%;min-height:420px;font:13px/1.5 ui-monospace,monospace}.flash{margin:12px 0}.muted{color:var(--muted)}.right{float:right}@media(max-width:900px){.layout{grid-template-columns:1fr}.side{display:grid;grid-template-columns:repeat(2,1fr)}.stats{grid-template-columns:1fr 1fr}}@media(max-width:560px){.app{padding:10px}.stats{grid-template-columns:1fr}.header{padding:14px}.headright{gap:8px}}
</style></head><body><div class="app">
<header class="header"><div class="brand">NEXUS <span>FILE MANAGER</span></div><div class="headright"><span>● ADMIN</span><a href="?logout=1">Logout</a></div></header>
<div class="layout"><aside class="side"><h4>FILE MANAGEMENT</h4><a class="nav active" href="?">▦ All Files</a><a class="nav" href="?dir=<?php echo rawurlencode(rel($ROOT)); ?>">▣ Account Home</a><h4>SERVER</h4><a class="nav" href="?dir=<?php echo rawurlencode(rel($ROOT)); ?>">▣ Account Home</a><h4>TOOLS</h4><a class="nav" href="?dir=<?php echo rawurlencode(rel($current)); ?>">↻ Refresh</a><div class="sub">Root: <?php echo h($ROOT); ?></div></aside>
<main class="main">
<div class="stats"><div class="stat"><small>FILES IN CURRENT FOLDER</small><strong><?php echo $allFiles; ?></strong></div><div class="stat"><small>FOLDERS IN CURRENT FOLDER</small><strong><?php echo $allDirs; ?></strong></div><div class="stat"><small>DISK FREE SPACE</small><strong><?php $free=@disk_free_space($ROOT);echo $free!==false?fmt_size((int)$free):'N/A'; ?></strong></div></div>
<?php if($ok)echo '<div class="notice flash">'.h($ok).'</div>';if($err)echo '<div class="notice error flash">'.h($err).'</div>';?>
<div class="path">SERVER / <?php echo h(rel($current)); ?></div>
<div class="toolbar">
<form method="post"><input type="hidden" name="csrf" value="<?php echo h($csrf); ?>"><input type="hidden" name="dir" value="<?php echo h(rel($current)); ?>"><input type="hidden" name="action" value="mkdir"><input name="name" placeholder="Folder name" required><button class="btn">+ New Folder</button></form>
<form method="post"><input type="hidden" name="csrf" value="<?php echo h($csrf); ?>"><input type="hidden" name="dir" value="<?php echo h(rel($current)); ?>"><input type="hidden" name="action" value="newfile"><input name="name" placeholder="File name" required><button class="btn">+ New File</button></form>
<form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="<?php echo h($csrf); ?>"><input type="hidden" name="dir" value="<?php echo h(rel($current)); ?>"><input type="hidden" name="action" value="upload"><input type="file" name="files[]" multiple required><button class="btn primary">Upload</button></form>
</div>
<div class="toolbar"><input class="search" id="search" placeholder="Search current folder..." oninput="filterRows()"><a class="btn" href="?dir=<?php echo rawurlencode(rel(dirname($current))); ?>">↑ Parent</a></div>
<div class="tablewrap"><table class="filetable"><thead><tr><th><input type="checkbox" onclick="document.querySelectorAll('.pick').forEach(x=>x.checked=this.checked)"></th><th>Name</th><th>Type</th><th>Size</th><th>Permissions</th><th>Modified</th><th>Actions</th></tr></thead><tbody id="rows">
<?php foreach($entries as $e):?><tr data-name="<?php echo h(strtolower($e['name'])); ?>"><td><input class="pick" type="checkbox"></td><td><div class="filetitle"><?php echo $e['dir']?'📁':'📄'; ?> <?php if($e['dir']):?><a href="?dir=<?php echo rawurlencode($e['path']); ?>"><?php echo h($e['name']); ?></a><?php else:echo h($e['name']);endif;?></div></td><td><?php echo $e['dir']?'Folder':strtoupper(pathinfo($e['name'],PATHINFO_EXTENSION)?:'FILE');?></td><td><?php echo $e['dir']?'—':fmt_size((int)$e['size']);?></td><td><span class="pill"><?php echo h($e['perm']);?></span></td><td><?php echo date('Y-m-d H:i',$e['mtime']);?></td><td><div class="actions">
<?php if(!$e['dir']):?><a class="btn mini" href="?download=<?php echo rawurlencode($e['path']); ?>">Download</a><?php endif;?>
<?php if(!$e['dir'] && $e['size']<=MAX_EDIT_BYTES && preg_match('/\.(php|phtml|txt|html?|css|js|json|xml|md|ini|conf|log|sql)$/i',$e['name'])):?><a class="btn mini" href="?dir=<?php echo rawurlencode(rel($current)); ?>&edit=<?php echo rawurlencode($e['path']);?>">Edit</a><?php endif;?>
<button class="btn mini" onclick="renameItem('<?php echo h($e['path']);?>','<?php echo h($e['name']);?>')">Rename</button>
<button class="btn mini" onclick="operationItem('copy','<?php echo h($e['path']);?>','<?php echo h($e['name']);?>')">Copy</button>
<button class="btn mini" onclick="operationItem('move','<?php echo h($e['path']);?>','<?php echo h($e['name']);?>')">Move</button>
<?php if($e['dir']):?><button class="btn mini" onclick="zipItem('<?php echo h($e['path']);?>','<?php echo h($e['name']);?>')">ZIP</button><?php endif;?>
<form method="post" onsubmit="return confirm('Delete this item?')"><input type="hidden" name="csrf" value="<?php echo h($csrf); ?>"><input type="hidden" name="dir" value="<?php echo h(rel($current)); ?>"><input type="hidden" name="item" value="<?php echo h($e['path']); ?>"><input type="hidden" name="action" value="delete"><button class="btn mini danger">Delete</button></form>
<form method="post"><input type="hidden" name="csrf" value="<?php echo h($csrf); ?>"><input type="hidden" name="dir" value="<?php echo h(rel($current)); ?>"><input type="hidden" name="item" value="<?php echo h($e['path']); ?>"><input type="hidden" name="action" value="chmod"><input type="hidden" name="mode" value="<?php echo $e['dir']?'755':'644';?>"><button class="btn mini">CHMOD</button></form>
<?php if(!$e['dir']&&strtolower(pathinfo($e['name'],PATHINFO_EXTENSION))==='zip'):?><form method="post"><input type="hidden" name="csrf" value="<?php echo h($csrf); ?>"><input type="hidden" name="dir" value="<?php echo h(rel($current)); ?>"><input type="hidden" name="item" value="<?php echo h($e['path']); ?>"><input type="hidden" name="action" value="unzip"><button class="btn mini">Unzip</button></form><?php endif;?>
</div></td></tr><?php endforeach;?></tbody></table></div>

<?php if(isset($_GET['edit'])&&$edit!==''):?><div class="editor"><h3>Code Editor</h3><form method="post"><input type="hidden" name="csrf" value="<?php echo h($csrf); ?>"><input type="hidden" name="dir" value="<?php echo h(rel($current)); ?>"><input type="hidden" name="item" value="<?php echo h((string)$_GET['edit']); ?>"><input type="hidden" name="action" value="save"><textarea name="content" spellcheck="false"><?php echo h($edit);?></textarea><p><button class="btn primary">Save Changes</button></p></form></div><?php endif;?>
</main></div></div>
<script>
function filterRows(){let q=document.getElementById('search').value.toLowerCase();document.querySelectorAll('#rows tr').forEach(r=>r.style.display=r.dataset.name.includes(q)?'':'none')}
function submitHidden(fields){let f=document.createElement('form');f.method='post';Object.entries(fields).forEach(([k,v])=>{let i=document.createElement('input');i.type='hidden';i.name=k;i.value=v;f.appendChild(i)});document.body.appendChild(f);f.submit()}
function operationItem(action,path,name){let dest=prompt('Destination folder path relative to account home (blank = current folder):','<?php echo h(rel($current));?>');if(dest===null)return;let newname=prompt('Name at destination:',name);if(newname===null||!newname.trim())return;submitHidden({csrf:'<?php echo h($csrf);?>',dir:'<?php echo h(rel($current));?>',item:path,action:action,destination:dest,newname:newname})}
function zipItem(path,name){let n=prompt('ZIP archive name:',name+'.zip');if(!n)return;submitHidden({csrf:'<?php echo h($csrf);?>',dir:'<?php echo h(rel($current));?>',item:path,action:'zip',name:n})}
function renameItem(path,name){let n=prompt('New name:',name);if(n===null||!n.trim())return;let f=document.createElement('form');f.method='post';[['csrf','<?php echo h($csrf);?>'],['dir','<?php echo h(rel($current));?>'],['item',path],['action','rename'],['name',n]].forEach(([k,v])=>{let i=document.createElement('input');i.type='hidden';i.name=k;i.value=v;f.appendChild(i)});document.body.appendChild(f);f.submit()}
</script></body></html>
