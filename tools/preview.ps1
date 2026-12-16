<#
 Rend l'accueil (index.php) avec le php de OVH, en lecture seule : le script passe
 par l'entrée standard, rien n'est ecrit sur le serveur.
   -Remote : dossier a scanner sur OVH (defaut ~/lab)
   -Json   : affiche la liste au lieu de la page
#>
param([string]$Remote = '~/lab', [switch]$Json, [string]$Out)
$repo = Split-Path $PSScriptRoot -Parent
$catalog = [Convert]::ToBase64String([IO.File]::ReadAllBytes("$repo\lab-catalog.json"))
$prefix = "<?php putenv('LAB_CATALOG_JSON=' . base64_decode('$catalog')); "
if ($Json) { $prefix += "`$_GET['format']='json'; " }
$prefix += "?>`n"
$php = $prefix + ([IO.File]::ReadAllText("$repo\index.php"))
$php = $php -replace "`r",''
$cmd = "LAB_ROOT=$Remote php"
$result = $php | ssh -o BatchMode=yes ovh $cmd
if ($Out) { $result | Set-Content -Encoding utf8 $Out } else { $result }
