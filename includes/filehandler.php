<?php

require_once __DIR__ . "/filesigning.php";

/**
 * Local (non-S3) user file stores.  filestore/ is web-readable (legacy and
 * public files); privfilestore/ is denied to direct web access and only
 * served through getfile.php.
 */
function getlocalstorebase($sec = "private") {
	$root = rtrim(dirname(__DIR__), '/\\');
	return $root . ($sec == "public" || $sec == "public-read" ? '/filestore/' : '/privfilestore/');
}
// returns array of both bases, private first
function getlocalstorebases() {
	return [getlocalstorebase("private"), getlocalstorebase("public")];
}
/**
 * Find a stored user file in either local store.
 * @return string|false full path
 */
function getlocalprivfilepath($key) {
	if (filesig_validkey($key) === false) {
		return false;
	}
	foreach (getlocalstorebases() as $base) {
		$path = realpath($base . $key);
		$realbase = realpath($base);
		if ($path !== false && $realbase !== false && is_file($path) &&
			strpos($path, $realbase . DIRECTORY_SEPARATOR) === 0
		) {
			return $path;
		}
	}
	return false;
}

function getfilehandlertype($filetype) {
	if ($filetype=='filehandlertype' || $filetype=='filehandlertypecfiles') {
		if (isset($GLOBALS[$filetype])) {
			return $GLOBALS[$filetype];
		} else {
			$GLOBALS['filehandlertype'] = 'local';
			$GLOBALS['filehandlertypecfiles'] = 'local';
			if (isset($GLOBALS['AWSkey'])) {
				$curdir = rtrim(dirname(__FILE__), '/\\');
				require_once "$curdir/S3.php";
				$GLOBALS['filehandlertype'] = 's3';
				if(isset($GLOBALS['CFG']['GEN']['AWSforcoursefiles']) && $GLOBALS['CFG']['GEN']['AWSforcoursefiles'] == true) {
					$GLOBALS['filehandlertypecfiles'] = 's3';
				}
			}
			return $GLOBALS[$filetype];
		}
	} else {
		return false;
	}
}

function storecontenttofile($content,$key,$sec="private") {
	$key = Sanitize::sanitizeFilePathAndCheckBlacklist($key);
	if (getfilehandlertype('filehandlertype') == 's3') {
		if ($sec=="public" || $sec=="public-read") {
			$sec = "public-read";
		} else {
			$sec = "private";
		}
		$s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
		if ($s3->putObject($content,$GLOBALS['AWSbucket'],$key,$sec)) {
			return true;
		} else {
			return false;
		}
	} else {
		$base = getlocalstorebase($sec);
		$dir = $base.dirname($key);
		$fn = basename($key);
		if (!is_dir($dir)) {
			mkdir_recursive($dir);
		}
		$fh = @fopen($dir.'/'.$fn,'wb');
		if ($fh) {
			fwrite($fh,$content);
			fclose($fh);
			return true;
		} else {
			return false;
		}
	}
}

function relocatecoursefileifneeded($file, $key, $sec="public") {
	if (getfilehandlertype('filehandlertypecfiles') == 's3') {
		if ($sec=="public" || $sec=="public-read") {
			$sec = "public-read";
		} else {
			$sec = "private";
		}
		$s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
		if ($s3->putObjectFile($file,$GLOBALS['AWSbucket'],'cfiles/'.$key,$sec)) {
			return true;
		} else {
			return false;
		}
	} else {
		return true;
	}
}

function relocatefileifneeded($file, $key, $sec="public") {
	if (getfilehandlertype('filehandlertypecfiles') == 's3') {
		if ($sec=="public" || $sec=="public-read") {
			$sec = "public-read";
		} else {
			$sec = "private";
		}
		$s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
		if ($s3->putObjectFile($file,$GLOBALS['AWSbucket'],$key,$sec)) {
			return getuserfileurl($key);
		} else {
			return false;
		}
	} else {
		return true;
	}
}

function getS3endpoint($key) {
	if (isset($GLOBALS['CFG']['S3']['altendpoint']) && 
		!preg_match('/(html|htm|xhtml|xml)$/i', $key)
	) {
		return 'https://'.$GLOBALS['CFG']['S3']['altendpoint'];
	}
	$endpoint = 'https://'.$GLOBALS['AWSbucket'].'.s3';
	if (isset($GLOBALS['CFG']['S3']['region'])) {
		$endpoint .= '.' . $GLOBALS['CFG']['S3']['region'];
	}
	$endpoint .= '.amazonaws.com';
	return $endpoint;
}
function relocategraphfileifneeded($file, $key) {
	global $imasroot;
	if (getfilehandlertype('filehandlertypecfiles') == 's3') {
		$s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
		if ($s3->putObjectFile($file,$GLOBALS['AWSbucket'],'gimgs/'.$key,"public-read")) {
			return getS3endpoint($key) . "/gimgs/$key";
		} else {
			return false;
		}
	} else {
		return $imasroot.'/filter/graph/imgs/'.$key;
	}
}
function getgraphfileurl($key) {
	global $imasroot;
	if (getfilehandlertype('filehandlertypecfiles') == 's3') {
		return getS3endpoint($key) . "/gimgs/$key";
	} else {
		return $imasroot.'/filter/graph/imgs/'.$key;
	}
}

/**
 * Validate an outbound HTTP(S) URL against SSRF.
 * Requires http(s) on port 80/443, no embedded credentials,
 * and all resolved DNS A/AAAA IPs must be public (non-private, non-reserved).
 */
function is_safe_outbound_url($url) {
	if (!is_string($url) || trim($url) === '') {
		return false;
	}
	$u = parse_url(trim($url));
	if ($u === false || empty($u['host']) || isset($u['user']) || isset($u['pass'])) {
		return false;
	}
	$scheme = strtolower($u['scheme'] ?? '');
	if ($scheme !== 'http' && $scheme !== 'https') {
		return false;
	}
	$port = $u['port'] ?? ($scheme === 'https' ? 443 : 80);
	if ($port != 80 && $port != 443) {
		return false;
	}
	$host = trim($u['host'], '[]');
	$ips = array();
	if (filter_var($host, FILTER_VALIDATE_IP)) {
		$ips[] = $host;
	} else {
		$records = @dns_get_record($host, DNS_A | DNS_AAAA);
		if (is_array($records)) {
			foreach ($records as $rec) {
				if (!empty($rec['ip'])) {
					$ips[] = $rec['ip'];
				} else if (!empty($rec['ipv6'])) {
					$ips[] = $rec['ipv6'];
				}
			}
		}
		if (empty($ips)) {
			$resolved = @gethostbynamel($host);
			if (is_array($resolved)) {
				$ips = $resolved;
			}
		}
	}
	if (empty($ips)) {
		return false;
	}
	foreach ($ips as $ip) {
		if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
			return false;
		}
	}
	return true;
}

//copies file at URL
function rehostfile($url, $keydir, $sec="public", $prependToFilename="") {
	if (!is_safe_outbound_url($url)) {return false;}

	$tmpdir = __dir__.'/../admin/import/tmp';
	if (!is_dir($tmpdir)) {
		mkdir($tmpdir);
	}
	//TODO: $url = Sanitize::url($url);
	$parseurl = parse_url($url);
	$fn =  Sanitize::sanitizeFilenameAndCheckBlacklist($prependToFilename.basename($parseurl['path'] ?? ''));
	$ctx = stream_context_create(array('http' => array('timeout' => 30, 'follow_location' => 0)));
	if (getfilehandlertype('filehandlertypecfiles') == 's3') {
		$copyres = @copy($url, $tmpdir.'/'.$fn, $ctx);
        if ($copyres === false) {
            return false;
        }
		if (preg_match('/\.svg$/i', $fn)) {
			require_once __DIR__ . '/svg-sanitizer/svgcleaner.php';
			sanitizeSvg(array('name' => $fn, 'tmp_name' => $tmpdir.'/'.$fn));
		}
		if ($sec=="public" || $sec=="public-read") {
			$sec = "public-read";
		} else {
			$sec = "private";
		}
		$s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
		if ($s3->putObjectFile($tmpdir.'/'.$fn,$GLOBALS['AWSbucket'],$keydir.'/'.$fn,$sec)) {
			@unlink($tmpdir.'/'.$fn);
			return $fn;
		} else {
			@unlink($tmpdir.'/'.$fn);
			return false;
		}
	} else {
		if (substr($keydir,0,7)=='cfiles/') {
			$base = rtrim(dirname(dirname(__FILE__)), '/\\').'/course/files/';
			$dir = $base.Sanitize::onlyInt(substr($keydir,7));
		} else if ($keydir=='qimages') {
			$dir = rtrim(dirname(dirname(__FILE__)), '/\\').'/assessment/qimages';
		} else {
			$base = rtrim(dirname(dirname(__FILE__)), '/\\').'/filestore/';
			$dir = $base.$keydir;
		}

		if (!is_dir($dir)) {
			mkdir_recursive($dir);
		}
		$copyres = @copy($url, $dir.'/'.$fn, $ctx);
        if ($copyres === false) {
            return false;
        }
		if (preg_match('/\.svg$/i', $fn)) {
			require_once __DIR__ . '/svg-sanitizer/svgcleaner.php';
			sanitizeSvg(array('name' => $fn, 'tmp_name' => $dir.'/'.$fn));
		}
		return $fn;
	}
}

function storeuploadedfile($id,$key,$sec="private") {
	$key = Sanitize::sanitizeFilePathAndCheckBlacklist($key);
	if (getfilehandlertype('filehandlertype') == 's3') {
		if ($sec=="public" || $sec=="public-read") {
			$sec = "public-read";
		} else {
			$sec = "private";
		}
		if (is_uploaded_file($_FILES[$id]['tmp_name'])) {
			downsizeimage($_FILES[$id]);
			if (stripos($_FILES[$id]['name'], '.svg') !== false || stripos($key, '.svg') !== false) {
				require_once __DIR__ . '/svg-sanitizer/svgcleaner.php';
				sanitizeSvg(array('name' => (stripos($key, '.svg') !== false ? $key : $_FILES[$id]['name']), 'tmp_name' => $_FILES[$id]['tmp_name']));
			}
			$s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
			// $_FILES[]['tmp_name'] is not user provided. This is safe.
			if ($s3->putObjectFile(realpath($_FILES[$id]['tmp_name']),$GLOBALS['AWSbucket'],$key,$sec)) {
				return true;
			} else {
				return false;
			}
		} else {
			return false;
		}
	} else {
		if (is_uploaded_file($_FILES[$id]['tmp_name'])) {
			downsizeimage($_FILES[$id]);
			if (stripos($_FILES[$id]['name'], '.svg') !== false || stripos($key, '.svg') !== false) {
				require_once __DIR__ . '/svg-sanitizer/svgcleaner.php';
				sanitizeSvg(array('name' => (stripos($key, '.svg') !== false ? $key : $_FILES[$id]['name']), 'tmp_name' => $_FILES[$id]['tmp_name']));
			}
			$base = getlocalstorebase($sec);
			$dir = $base.dirname($key);
			$fn = basename($key);
			if (!is_dir($dir)) {
				mkdir_recursive($dir);
			}
			if (move_uploaded_file($_FILES[$id]['tmp_name'],$dir.'/'.$fn)) {
				return true;
			} else {
				return false;
			}
		} else {
			return false;
		}
	}
}

function storeimportfile($id, $ext = '.imas') {
	$key = uniqid() . $ext;
	$key = Sanitize::sanitizeFilePathAndCheckBlacklist($key);
	if (getfilehandlertype('filehandlertypecfiles') == 's3') {
		$sec = "private";
		if (is_uploaded_file($_FILES[$id]['tmp_name'])) {
			$s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
			// $_FILES[]['tmp_name'] is not user provided. This is safe.
			if ($s3->putObjectFile(realpath($_FILES[$id]['tmp_name']),$GLOBALS['AWSbucket'],'import/'.$key,$sec)) {
				return $key;
			} else {
				return false;
			}
		} else {
			return false;
		}
	} else {
		if (is_uploaded_file($_FILES[$id]['tmp_name'])) {
			$base = rtrim(dirname(dirname(__FILE__)), '/\\').'/admin/import/';
			if (move_uploaded_file($_FILES[$id]['tmp_name'], $base.$key)) {
				return $key;
			} else {
				return false;
			}
		} else {
			return false;
		}
	}
}

function storeimportcontent($content, $ext = '.json', $key = null) {
	if ($key === null) {
		$key = str_replace('.', '', uniqid('', true)) . $ext;
	}
	$key = Sanitize::sanitizeFilePathAndCheckBlacklist($key);
	if (getfilehandlertype('filehandlertypecfiles') == 's3') {
		$s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
		if ($s3->putObject($content,$GLOBALS['AWSbucket'],'import/'.$key,'private')) {
			return $key;
		} else {
			return false;
		}
	} else {
		$base = rtrim(dirname(dirname(__FILE__)), '/\\').'/admin/import/';
		if (!is_dir($base)) {
			mkdir_recursive($base);
		}
		if (file_put_contents($base.$key, $content) !== false) {
			return $key;
		} else {
			return false;
		}
	}
}

function getimportfilepath($key) {
	$key = Sanitize::sanitizeFilePathAndCheckBlacklist($key);
	if (getfilehandlertype('filehandlertypecfiles') == 's3') {
		$s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
		return $s3->queryStringGet($GLOBALS['AWSbucket'],'import/'.$key,7200);
	} else {
		$base = rtrim(dirname(dirname(__FILE__)), '/\\').'/admin/import/';
		return $base . $key;
	}
}
function deleteimport($key) {
	$key = Sanitize::sanitizeFilePathAndCheckBlacklist($key);
	if (getfilehandlertype('filehandlertypecfiles') == 's3') {
		$s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
		$s3->deleteObject($GLOBALS['AWSbucket'],'import/'.$key);
	} else {
		$base = rtrim(dirname(dirname(__FILE__)), '/\\').'/admin/import/';
		$realbase = realpath($base);
		$targetPath = realpath($base.$key);
		if ($targetPath !== false && $realbase !== false && strpos($targetPath, $realbase . DIRECTORY_SEPARATOR) === 0) {
			@unlink($targetPath);
		}
	}
}

function downsizeimage($fileinfo) {
	if (preg_match('/\.(jpg|jpeg)/', $fileinfo['name'])) {
		$imgdata = getimagesize($fileinfo['tmp_name']);
		if ($imgdata === false || $imgdata[2] !== IMAGETYPE_JPEG) {
			return;
		}
        $exif = false;
        if (function_exists('exif_read_data')) {
            $exif = @exif_read_data($fileinfo['tmp_name']);
		}
		$changed = false;
		if ((min($imgdata[0],$imgdata[1])>1000 || !empty($exif['Orientation'])) &&
		   ($imgdata[0]*$imgdata[1]*3*2/1048576 < 80)) {  //make sure mem use will be under 80MB
			if (min($imgdata[0],$imgdata[1])>1000) {
				$r = $imgdata[0]/$imgdata[1]; // width/height
				$image = imagecreatefromjpeg($fileinfo['tmp_name']);
				if ($imgdata[0]>$imgdata[1]) { //width bigger than height
					$newh = 1000;
					$neww = round($r*$newh);
				} else {
					$neww = 1000;
					$newh = round($neww/$r);
				}
				$dst = imagecreatetruecolor($neww, $newh);
				imagecopyresampled($dst, $image, 0, 0, 0, 0, $neww, $newh, $imgdata[0], $imgdata[1]);
                $changed = true;
			} else {
				$dst = imagecreatefromjpeg($fileinfo['tmp_name']);
			}
			if (isset($exif['Orientation']) && $exif['Orientation']>1) {
				switch($exif['Orientation']) {
					case 3:
					    $dst = imagerotate($dst, 180, 0);
					    $changed = true;
					    break;
					case 6:
					    $dst = imagerotate($dst, -90, 0);
					    $changed = true;
					    break;
					case 8:
					    $dst = imagerotate($dst, 90, 0);
					    $changed = true;
					    break;
				}
			}
            if ($changed) {
			    imagejpeg($dst, $fileinfo['tmp_name'], 90);
            }
		}
	}
}

function storeuploadedcoursefile($id,$key,$sec="public-read",$overwrite=false) {
	$key = Sanitize::sanitizeFilePathAndCheckBlacklist($key);
	if (!is_uploaded_file($_FILES[$id]['tmp_name'])) {
		return false;
	}
	if (stripos($_FILES[$id]['name'], '.svg') !== false || stripos($key, '.svg') !== false) {
		require_once __DIR__ . '/svg-sanitizer/svgcleaner.php';
		sanitizeSvg(array('name' => (stripos($key, '.svg') !== false ? $key : $_FILES[$id]['name']), 'tmp_name' => $_FILES[$id]['tmp_name']));
	}
	if (getfilehandlertype('filehandlertypecfiles') == 's3') {
		if ($sec=="public" || $sec=="public-read") {
			$sec = "public-read";
		} else {
			$sec = "private";
		}
		if (is_uploaded_file($_FILES[$id]['tmp_name'])) {
			$s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
			$t=0;
			$fn = $key;
			while (!$overwrite && $s3->getObjectInfo($GLOBALS['AWSbucket'], 'cfiles/'.$key, false) !==false) {
				$key = substr($fn,0,strpos($fn,"."))."_$t".strstr($fn,".");
				$t++;
			}
			// $_FILES[]['tmp_name'] is not user provided. This is safe.
			if ($s3->putObjectFile(realpath($_FILES[$id]['tmp_name']),$GLOBALS['AWSbucket'],'cfiles/'.$key,$sec)) {
				return $key;
			} else {
				return false;
			}
		} else {
			return false;
		}
	} else {
		if (is_uploaded_file($_FILES[$id]['tmp_name'])) {
			$base = rtrim(dirname(dirname(__FILE__)), '/\\').'/course/files/';
			$dir = $base.dirname($key);
			$fn = basename($key);
			$keydir = dirname($key);
			if (!is_dir($dir)) {
				mkdir_recursive($dir);
			}
			$t=0; $tfn = $fn;
			while(!$overwrite && file_exists($dir.'/'.$fn)){
				$fn = substr($tfn,0,strpos($tfn,"."))."_$t".strstr($tfn,".");
				$t++;
			}
			if (move_uploaded_file($_FILES[$id]['tmp_name'],$dir.'/'.$fn)) {
				return $keydir.'/'.$fn;
			} else {
				return false;
			}
		} else {
			return false;
		}
	}
}
/**
 * Append a short content hash to a filename, e.g. graph.jpg -> graph-pTwnWk53.jpg,
 * so generic names are unlikely to collide in a shared directory.
 * The suffix is the first 8 chars of the base64url-encoded MD5 of the file contents.
 * If the name already ends with that same suffix (e.g. re-importing), it is left alone.
 * If it ends with a different suffix that looks like an earlier hash (e.g. a downloaded
 * file was edited and re-uploaded), that suffix is replaced rather than stacked.
 * To avoid stripping ordinary words, a previous hash must contain an uppercase letter
 * and a lowercase letter or digit; most real hashes do, and those that don't just get
 * a second suffix.
 */
function addfilehashsuffix($filename, $filepath) {
	$md5 = @md5_file($filepath, true);
	if ($md5 === false) {
		return $filename;
	}
	$suffix = '-' . substr(strtr(base64_encode($md5), '+/', '-_'), 0, 8);
	$dot = strrpos($filename, '.');
	if ($dot !== false && strpos($filename, '/', $dot) !== false) {
		$dot = false; // dot is in a directory part, not the filename
	}
	$stem = ($dot === false) ? $filename : substr($filename, 0, $dot);
	$ext = ($dot === false) ? '' : substr($filename, $dot);
	if (substr($stem, -strlen($suffix)) === $suffix) {
		return $filename;
	}
	if (preg_match('/^(.+)-([A-Za-z0-9_\-]{8})$/', $stem, $m) &&
		preg_match('/[A-Z]/', $m[2]) && preg_match('/[a-z0-9]/', $m[2])
	) {
		$stem = $m[1];
	}
	$stem = substr($stem, 0, 80); // keep total length within imas_qimages.filename
	return $stem . $suffix . $ext;
}

/**
 * Store a file in qimages, adding a content-hash suffix to the name.
 * If a file with the chosen name already exists with identical contents (full MD5 match),
 * it is reused rather than storing another copy; otherwise _0, _1, ... is appended
 * until an unused or identical file is found. Never overwrites a different file.
 * Safe to share files between imas_qimages rows: all deletion paths check for
 * remaining references before deleting the file.
 * @param string $tmp   path to the source file (not user-provided)
 * @param string $name  sanitized filename, with no directory part
 * @param string $sec   S3 ACL
 * @param bool   $move  use move_uploaded_file instead of copy (for PHP uploads)
 * @return string|false  stored filename
 */
function storeqimagewithreuse($tmp, $name, $sec = 'public-read', $move = false) {
	if (preg_match('/\.svg$/i', $name)) {
		require_once __DIR__ . '/svg-sanitizer/svgcleaner.php';
		sanitizeSvg(array('name' => $name, 'tmp_name' => $tmp));
	}
	$name = addfilehashsuffix($name, $tmp);
	$md5 = @md5_file($tmp);
	$dot = strrpos($name, '.');
	$stem = ($dot === false) ? $name : substr($name, 0, $dot);
	$ext = ($dot === false) ? '' : substr($name, $dot);
	$fn = $name;
	$t = 0;
	if (getfilehandlertype('filehandlertypecfiles') == 's3') {
		$s3 = new S3($GLOBALS['AWSkey'], $GLOBALS['AWSsecret']);
		// HEAD returns the ETag, which is the MD5 for single-part uploads like ours
		while (($info = $s3->getObjectInfo($GLOBALS['AWSbucket'], 'qimages/' . $fn)) !== false) {
			if ($md5 !== false && isset($info['hash']) &&
				strtolower(trim($info['hash'], '"')) === $md5
			) {
				return $fn;
			}
			$fn = $stem . '_' . $t . $ext;
			$t++;
		}
		return $s3->putObjectFile(realpath($tmp), $GLOBALS['AWSbucket'], 'qimages/' . $fn, $sec) ? $fn : false;
	} else {
		$dir = rtrim(dirname(dirname(__FILE__)), '/\\') . '/assessment/qimages';
		if (!is_dir($dir)) {
			mkdir_recursive($dir);
		}
		while (file_exists($dir . '/' . $fn)) {
			if ($md5 !== false && @md5_file($dir . '/' . $fn) === $md5) {
				return $fn;
			}
			$fn = $stem . '_' . $t . $ext;
			$t++;
		}
		if ($move) {
			$ok = move_uploaded_file($tmp, $dir . '/' . $fn);
		} else {
			$ok = @copy($tmp, $dir . '/' . $fn);
		}
		return $ok ? $fn : false;
	}
}

function storeuploadedqimage($id,$key,$sec="public-read") {
	$key = basename(Sanitize::sanitizeFilePathAndCheckBlacklist($key));
	if (!is_uploaded_file($_FILES[$id]['tmp_name'])) {
		return false;
	}
	if ($sec=="public" || $sec=="public-read") {
		$sec = "public-read";
	} else {
		$sec = "private";
	}
	// $_FILES[]['tmp_name'] is not user provided. This is safe.
	return storeqimagewithreuse($_FILES[$id]['tmp_name'], $key, $sec, true);
}

/**
 * Get the MD5 hex digest of a stored qimage (local file or S3 ETag), or '' if unavailable.
 */
function getqimagemd5($filename) {
	if (!is_string($filename) || $filename === '' || substr($filename, 0, 4) === 'http') {
		return '';
	}
	if (strpos($filename, '/') !== false || strpos($filename, '\\') !== false || $filename === '.' || $filename === '..') {
		return '';
	}
	if (getfilehandlertype('filehandlertypecfiles') == 's3') {
		$s3 = new S3($GLOBALS['AWSkey'], $GLOBALS['AWSsecret']);
		$info = $s3->getObjectInfo($GLOBALS['AWSbucket'], 'qimages/' . $filename);
		if ($info !== false && isset($info['hash'])) {
			$hash = strtolower(trim($info['hash'], '"'));
			if (preg_match('/^[0-9a-f]{32}$/', $hash)) {
				return $hash;
			}
		}
		return '';
	} else {
		$path = rtrim(dirname(dirname(__FILE__)), '/\\') . '/assessment/qimages/' . $filename;
		if (is_file($path)) {
			$md5 = @md5_file($path);
			return ($md5 !== false) ? strtolower($md5) : '';
		}
		return '';
	}
}

/**
 * Store a temp image file in qimages (never overwrites a different file; reuses an identical one).
 * The caller remains responsible for deleting $tmp.
 * @return string|false  stored filename
 */
function storeqimagefile($tmp, $desiredName) {
	$name = Sanitize::sanitizeFilenameAndCheckBlacklist($desiredName);
	return storeqimagewithreuse($tmp, $name);
}

function getasidfileurl($file) {
	global $imasroot;
	if (getfilehandlertype('filehandlertype') == 's3') {
		$s3object = "adata/$file";
		$s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
		return $s3->queryStringGet($GLOBALS['AWSbucket'],$s3object,7200);
	} else {
		return getprivfileurl('adata/'.$file);
	}
}

function getasidfilepath($file) {
	global $imasroot;
	if (getfilehandlertype('filehandlertype') == 's3') {
		$s3object = "adata/$file";
		$s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
		return $s3->queryStringGet($GLOBALS['AWSbucket'],$s3object,7200);
	} else {
		$path = getlocalprivfilepath('adata/'.$file);
		if ($path !== false) {
			return $path;
		}
		$base = rtrim(dirname(dirname(__FILE__)), '/\\');
		return $base.'/filestore/adata/'.$file;
	}
}

/*
function deleteasidfilesfromstring($str) {
	if (getfilehandlertype('filehandlertype') =='s3') {
		$s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
		$deled = array();
		$n = preg_match_all('/@FILE:(.+?)@/',$str,$matches);
		if ($n==0 || $n===false) {return 0;}
		foreach($matches[1] as $file) {
			if (in_array($file,$deled)) { continue;}
			$s3object = "adata/$file";
			if($s3->deleteObject($GLOBALS['AWSbucket'],$s3object)) {
				$deled[] = $file;
			}
		}
		return count($deled);
	}
}
*/

//need to exclude asid or agroupid we're deleting from
function deleteasidfilesfromstring2($str,$tosearchby,$val,$aid=null) {
	global $DBH;

	if ($tosearchby == 'id') {
		if (is_array($val)) {
			$keylist = implode(',', array_map('intval', $val));
			$searchnot = "id NOT IN ($keylist)";
		} else {
			$val = intval($val);
			$searchnot = "id<>$val";
		}
	} else if ($tosearchby == 'agroupid') {
		if (is_array($val)) {
			$keylist = implode(',', array_map('intval', $val));
			$searchnot = "agroupid NOT IN ($keylist)";
		} else {
			$val = intval($val);
			$searchnot = "agroupid<>$val";
		}
	} else {
		return 0;
	}

	if ($aid != null) {
		if (is_array($aid)) {
			$keylist = implode(',', array_map('intval', $aid));
			$searchnot .= " AND assessmentid IN ($keylist)";
		} else {
			$aid = intval($aid);
			$searchnot .= " AND assessmentid=$aid";
		}
	}
	$n = preg_match_all('/@FILE:(.+?)@/',$str,$matches);
	if ($n==0 || $n===false) {return 0;}
	$todel = $matches[1];

	$valarr = array();
	$lookforph = array();
	foreach ($matches[1] as $file) {
		$lookforph[] = "lastanswers LIKE ? OR bestlastanswers LIKE ? OR reviewlastanswers LIKE ?";
		array_push($valarr, "%$file%", "%$file%", "%$file%");
	}
	$lookforstr = implode(' OR ',$lookforph);
	//$searchnot santized above
	if ($aid != null) {
		$stm = $DBH->prepare("SELECT lastanswers,bestlastanswers,reviewlastanswers FROM imas_assessment_sessions WHERE $searchnot AND ($lookforstr)");
		$stm->execute($valarr);
		$skip = array();
		while ($row = $stm->fetch(PDO::FETCH_NUM)) {
			preg_match_all('/@FILE:(.+?)@/',$row[0].$row[1].$row[2],$exmatch);
			//remove from todel list all files found in other sessions
			$todel = array_diff($todel,$exmatch[1]);
		}
	}
	$deled = array();
	if (getfilehandlertype('filehandlertype') == 's3') {
		$s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
		foreach($todel as $file) {
			if (in_array($file,$deled)) { continue;}
			$s3object = "adata/$file";
			if($s3->deleteObject($GLOBALS['AWSbucket'],$s3object)) {
				$deled[] = $file;
			}
		}
	} else {
		foreach($todel as $file) {
			if (in_array($file,$deled)) { continue;}
			if (unlinklocaluserfile('adata/'.$file)) {
				$deled[] = $file;
			}
		}
	}

	return count($deled);
}

// Delete files from assess2 records on unenroll.
function deleteAssess2FilesOnUnenroll($tounenroll, $aids, $groupassess) {
	global $DBH;
	if (count($aids) == 0 || count($tounenroll) == 0) {
		return 0;
	}
	// look up any assessment records for these users/aids and pull out any
	// file uploads in them
	$aidlist = implode(',', array_map('intval', $aids));
	$userlist = implode(',', array_map('intval', $tounenroll));
	$query = "SELECT assessmentid,scoreddata,practicedata FROM imas_assessment_records ";
	$query .= "WHERE assessmentid IN ($aidlist) AND userid IN ($userlist)";
	$stm = $DBH->query($query);
	$todel = [];
	$tomaybedel = [];
	$tolookupaid = [];
	while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
		$scoreddata = Sanitize::gzexpand($row['scoreddata']);
		$practicedata = $row['practicedata']==''?'':Sanitize::gzexpand($row['practicedata']);
		preg_match_all('/@FILE:(.+?)@/', $scoreddata.$practicedata, $matches);
		foreach ($matches[1] as $file) {
			// if it's a group asssess, we'll look to see if anyone else is using
			// the same file later
			if (in_array($row['assessmentid'], $groupassess)) {
				if (!in_array($file, $tomaybedel)) {
					$tomaybedel[] = $file;
				}
				if (!in_array($row['assessmentid'], $tolookupaid)) {
					$tolookupaid[] = $row['assessmentid'];
				}
			} else {
				if (!in_array($file,$todel)) {
					$todel[] = $file;
				}
			}
		}
	}
	if (count($tolookupaid)>0) {
		// these are the group assessments that had files.
		// look up other assessment records for same assessment but other students
		// Remove any tomaybedel files that are used elsewhere
		$aidlist2 = implode(',', array_map('intval', $tolookupaid));
		$query = "SELECT assessmentid,scoreddata,practicedata FROM imas_assessment_records ";
		$query .= "WHERE assessmentid IN ($aidlist2) AND userid NOT IN ($userlist)";
		$stm = $DBH->query($query);
		while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
			$scoreddata = Sanitize::gzexpand($row['scoreddata']);
			$practicedata = Sanitize::gzexpand($row['practicedata']);
			preg_match_all('/@FILE:(.+?)@/', $scoreddata.$practicedata, $exmatch);
			//remove from tolookup list all files found in other sessions
			$tomaybedel = array_diff($tomaybedel, $exmatch[1]);
			if (count($tomaybedel)===0) {
				break;
			}
		}
	}
	// combine the lists
	$todel = array_unique(array_merge($todel, $tomaybedel));

	//$deled = array();
	$delcnt = 0;
	if (getfilehandlertype('filehandlertype') == 's3') {
		$s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
		$todelchunks = array_chunk($todel, 500);
		foreach ($todelchunks as $todelarr) {
			$todelarr = array_map(function($item) {
				return 'adata/' . str_replace('\\/','/',$item);
			}, $todelarr);
			if ($s3->deleteObjects($GLOBALS['AWSbucket'], $todelarr)) {
				$delcnt += count($todelarr);
			}
		}
		/*foreach($todel as $file) {
			if (in_array($file,$deled)) { continue;}
			$s3object = "adata/$file";
			if($s3->deleteObject($GLOBALS['AWSbucket'],$s3object)) {
				$deled[] = $file;
			}
		}
		*/
	} else {
		foreach($todel as $file) {
			if (in_array($file,$deled)) { continue;}
			if (unlinklocaluserfile('adata/'.$file)) {
				$deled[] = $file;
			}
		}
	}
	return $delcnt; //count($deled);
}

function deleteasidfilesbyquery2($tosearchby,$val,$aid=null,$lim=0) {
	global $DBH;

	$lim = intval($lim);
	if ($tosearchby == 'id') {
		if (is_array($val)) {
			$keylist = implode(',', array_map('intval', $val));
			$searchwhere = "id IN ($keylist)";
			$searchnot = "id NOT IN ($keylist)";
		} else {
			$val = intval($val);
			$searchwhere = "id=$val";
			$searchnot = "id<>$val";
		}
	} else if ($tosearchby == 'agroupid') {
		if (is_array($val)) {
			$keylist = implode(',', array_map('intval', $val));
			$searchwhere = "agroupid IN ($keylist)";
			$searchnot = "agroupid NOT IN ($keylist)";
		} else {
			$val = intval($val);
			$searchwhere = "agroupid=$val";
			$searchnot = "agroupid<>$val";
		}
	} else if ($tosearchby == 'userid') {
		if (is_array($val)) {
			$keylist = implode(',', array_map('intval', $val));
			$searchwhere = "userid IN ($keylist)";
			$searchnot = "userid NOT IN ($keylist)";
		} else {
			$val = intval($val);
			$searchwhere = "userid=$val";
			$searchnot = "userid<>$val";
		}
	} else {
		return 0;
	}
	
	if ($aid === null && $tosearchby!='userid') {
		$stm = $DBH->query("SELECT assessmentid FROM imas_assessment_sessions WHERE $searchwhere");
		$aid = $stm->fetchColumn(0);
	}
	if ($aid != null) {
		if (is_array($aid)) {
			$keylist = implode(',', array_map('intval', $aid));
			$searchwhere .= " AND assessmentid IN ($keylist)";
			$searchnot .= " AND assessmentid IN ($keylist)";
		} else {
			$aid = intval($aid);
			$searchwhere .= " AND assessmentid=$aid";
			$searchnot .= " AND assessmentid=$aid";
		}
	}
	if ($lim>0) {
		$searchwhere .= " LIMIT $lim";
	}
	//searchwhere is sanitized above
	$stm = $DBH->query("SELECT lastanswers,bestlastanswers,reviewlastanswers FROM imas_assessment_sessions WHERE $searchwhere");
	if ($stm->rowCount()==0) {return 0;}
	$todel = array();
	while ($row = $stm->fetch(PDO::FETCH_NUM)) {
		preg_match_all('/@FILE:(.+?)@/',$row[0].$row[1].$row[2],$matches);
		foreach ($matches[1] as $file) {
			if (!in_array($file,$todel)) {
				$todel[] = $file;
			}
		}
	}
	if (count($todel)==0) {return 0;}
	$valarr = array();
	$lookforph = array();
	foreach ($todel as $file) {
		$lookforph[] = "lastanswers LIKE ? OR bestlastanswers LIKE ? OR reviewlastanswers LIKE ?";
		array_push($valarr, "%$file%", "%$file%", "%$file%");
	}
	$lookforstr = implode(' OR ',$lookforph);
	if ($aid != null) {
		$stm = $DBH->prepare("SELECT lastanswers,bestlastanswers,reviewlastanswers FROM imas_assessment_sessions WHERE $searchnot AND ($lookforstr)");
		$stm->execute($valarr);
		$skip = array();
		while ($row = $stm->fetch(PDO::FETCH_NUM)) {
			preg_match_all('/@FILE:(.+?)@/',$row[0].$row[1].$row[2],$exmatch);
			//remove from todel list all files found in other sessions
			$todel = array_diff($todel,$exmatch[1]);
		}
	}
	$deled = array();

	if (getfilehandlertype('filehandlertype') == 's3') {
		$s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
		foreach($todel as $file) {
			if (in_array($file,$deled)) { continue;}
			$s3object = "adata/$file";
			if($s3->deleteObject($GLOBALS['AWSbucket'],$s3object)) {
				$deled[] = $file;
			}
		}
	} else {
		foreach($todel as $file) {
			if (in_array($file,$deled)) { continue;}
			if (unlinklocaluserfile('adata/'.$file)) {
				$deled[] = $file;
			}
		}
	}
	return count($deled);
}
/*
//wherearr array of imas_assessment_sessions id=>val for WHERE
function deleteasidfilesbyquery($wherearr,$lim=0) {
	if (getfilehandlertype('filehandlertype') == 's3') {
		//$s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
		$delcnt = 0;
		if (count($wherearr)==0) {
			return false;
		}
		$conds = array();
		foreach($wherearr as $id=>$key) {
			if (is_array($key)) {
				$keylist = "'".implode("','",$key)."'";
				$conds[] = "$id IN ($keylist)";
			} else {
				$conds[] = "$id='$key'";
			}
		}
		$cond = implode(' AND ',$conds);
		$query = "SELECT id,agroupid,lastanswers,bestlastanswers,reviewlastanswers,assessmentid FROM imas_assessment_sessions WHERE $cond";
		$result = mysql_query($query) or die("Query failed : $query " . mysql_error());
		$cnt = 0;
		while (($row = mysql_fetch_row($result)) && ($lim==0 || $cnt<$lim)) {
			if (strpos($row[2].$row[3].$row[4],'FILE:')===false) { continue;}
			$delcnt += deleteasidfilesfromstring($row[2].$row[3].$row[4]);
			$cnt++;
		}
		return $delcnt;
	}
}

*/
//delete all assessment files for an assessmentid
function deleteallaidfiles($aid) {
	$aid = intval($aid);
	$delcnt = 0;
	if (getfilehandlertype('filehandlertype') == 's3') {
		$s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
		$arr = $s3->getBucket($GLOBALS['AWSbucket'],"adata/$aid/");
		if ($arr!=false) {
			$delcnt = deleteFilesFromGetBucketCall($s3,$arr);
		}

	} else {
		if (($delcnt = unlinkRecursiveBothStores("adata/$aid"))==0) {
			return false;
		}
	}
	return $delcnt;
}


/**
 * List a user's editor-uploaded files, including those in afiles/$aid/ subfolders
 * (uploads made inside assessments, which are locked from overwrite/delete)
 */
function getuserfiles($uid,$img=false) {
	if (getfilehandlertype('filehandlertype') == 's3') {
		$s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
		$arr = $s3->getBucket($GLOBALS['AWSbucket'],"ufiles/$uid/");
		if ($arr!=false) {
			if ($img) {
				$imgext = array(".gif",".jpg",".png",".jpeg",".svg",".webp");
				foreach ($arr as $k=>$v) {
					if (!in_array(strtolower(strrchr($arr[$k]['name'],".")),$imgext)) {
						unset($arr[$k]);
					}
				}
			}
			return $arr;
		} else {
			return array();
		}
	} else {
		$imgext = array(".gif",".jpg",".png",".jpeg",".svg",".webp");
		$arr = array();
		$seen = array();
		$k = 0;
		$pubbase = getlocalstorebase("public");
		$subs = array('');
		foreach (getlocalstorebases() as $base) {
			if ($handle = @opendir($base."ufiles/$uid/afiles")) {
				while (false !== ($d=readdir($handle))) {
					if (ctype_digit($d) && is_dir($base."ufiles/$uid/afiles/$d")) {
						$subs["afiles/$d/"] = "afiles/$d/";
					}
				}
				closedir($handle);
			}
		}
		foreach ($subs as $sub) {
			foreach (getlocalstorebases() as $base) {
				if ($handle = @opendir($base."ufiles/$uid/$sub")) {
					while (false !== ($file=readdir($handle))) {
						if ($file != "." && $file != ".." && !is_dir($base."ufiles/$uid/$sub".$file) && !isset($seen[$sub.$file])) {
							$seen[$sub.$file] = true;
							if ($img && !in_array(strtolower(strrchr($file,".")),$imgext)) {
								continue;
							}
							$arr[$k]['name'] = "ufiles/$uid/$sub$file";
							$arr[$k]['time'] = @filemtime($base."ufiles/$uid/$sub".$file);
							$arr[$k]['size'] = @filesize($base."ufiles/$uid/$sub".$file);
							$arr[$k]['public'] = ($base === $pubbase);
							$k++;
						}
					}
					closedir($handle);
				}
			}
		}
		return $arr;
	}
}
function deleteuserfile($uid,$file) {
	$safeFilename = Sanitize::sanitizeFilenameAndCheckBlacklist($file);
	if (getfilehandlertype('filehandlertype') == 's3') {
		$s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
		$s3object = "ufiles/$uid/$safeFilename";
		if($s3->deleteObject($GLOBALS['AWSbucket'],$s3object)) {
			return true;
		}else {
			return false;
		}
	} else {
		if (unlinklocaluserfile("ufiles/$uid/$safeFilename")) {
			return true;
		} else {
			return false;
		}
	}
}

function deleteforumfile($postid,$file) {
	$postid = Sanitize::simpleString($postid);
	$safeFilename = Sanitize::sanitizeFilenameAndCheckBlacklist($file);
	if (getfilehandlertype('filehandlertype') == 's3') {
		$s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
		$s3object = "ffiles/$postid/$safeFilename";
		if($s3->deleteObject($GLOBALS['AWSbucket'],$s3object)) {
			return true;
		}else {
			return false;
		}
	} else {
		if (unlinklocaluserfile("ffiles/$postid/$safeFilename")) {
			return true;
		} else {
			return false;
		}
	}
}

function deletecoursefile($file) {
	$safeFilename = Sanitize::sanitizeFilePathAndCheckBlacklist($file);
	if (getfilehandlertype('filehandlertypecfiles') == 's3') {
		$s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
		$s3object = "cfiles/$safeFilename";
		if($s3->deleteObject($GLOBALS['AWSbucket'],$s3object)) {
			return true;
		}else {
			return false;
		}
	} else {
		$base = rtrim(dirname(dirname(__FILE__)), '/\\').'/course/files';
		if (@unlink($base."/$safeFilename")) {
			return true;
		} else {
			return false;
		}
	}
}

function deletecoursefiles($files) {
    if (getfilehandlertype('filehandlertypecfiles') == 's3') {
        $s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
        $fileuris = [];
        foreach ($files as $file) {
            $safeFilename = Sanitize::sanitizeFilePathAndCheckBlacklist($file);
            $fileuris[] = "cfiles/$safeFilename";
        }
        if ($s3->deleteObjects($GLOBALS['AWSbucket'], $fileuris)) {
            return true;
        } else {
            return false;
        }
    } else {
        $base = rtrim(dirname(dirname(__FILE__)), '/\\').'/course/files';
        $success = true;
        foreach ($files as $file) {
            $safeFilename = Sanitize::sanitizeFilePathAndCheckBlacklist($file);
            if (@unlink($base."/$safeFilename")) {
            } else {
                $success = false;
            }
        }
        return $success;
    }
}

function deleteqimage($file) {
	if (getfilehandlertype('filehandlertypecfiles') == 's3') {
		$safeFilename = preg_replace('/[^\w\.]/','', $file);
		$s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
		$s3object = "qimages/$safeFilename";
		if($s3->deleteObject($GLOBALS['AWSbucket'],$s3object)) {
			return true;
		}else {
			return false;
		}
	} else {
		$safeFilename = Sanitize::sanitizeFilenameAndCheckBlacklist($file);
		$base = rtrim(dirname(dirname(__FILE__)), '/\\').'/assessment/qimages';
		if (@unlink($base."/$safeFilename")) {
			return true;
		} else {
			return false;
		}
	}
}

function deleteqimages($files) {
	if (empty($files)) {
		return true;
	}
	if (getfilehandlertype('filehandlertypecfiles') == 's3') {
		$s3 = new S3($GLOBALS['AWSkey'], $GLOBALS['AWSsecret']);
		$fileuris = array();
		foreach ($files as $file) {
			$safeFilename = Sanitize::sanitizeFilenameAndCheckBlacklist($file);
			if ($safeFilename !== '') {
				$fileuris[] = "qimages/$safeFilename";
			}
		}
		$success = true;
		foreach (array_chunk($fileuris, 500) as $chunk) {
			if (!$s3->deleteObjects($GLOBALS['AWSbucket'], $chunk)) {
				$success = false;
			}
		}
		return $success;
	} else {
		$base = rtrim(dirname(dirname(__FILE__)), '/\\') . '/assessment/qimages';
		$success = true;
		foreach ($files as $file) {
			$safeFilename = Sanitize::sanitizeFilenameAndCheckBlacklist($file);
			if ($safeFilename !== '' && !@unlink($base . "/$safeFilename")) {
				$success = false;
			}
		}
		return $success;
	}
}

function deletefilebykey($key) {
	$safeFilename = Sanitize::sanitizeFilePathAndCheckBlacklist($key);
	if (getfilehandlertype('filehandlertype') == 's3') {
		$s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
		$s3object = $safeFilename;
		if($s3->deleteObject($GLOBALS['AWSbucket'],$s3object)) {
			return true;
		}else {
			return false;
		}
	} else {
		if (unlinklocaluserfile($safeFilename)) {
			return true;
		} else {
			return false;
		}
	}
}

function deleteallpostfiles($postid) {
	$postid = Sanitize::onlyInt($postid);
	$delcnt = 0;
	if (getfilehandlertype('filehandlertype') == 's3') {
		$s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
		$arr = $s3->getBucket($GLOBALS['AWSbucket'],"ffiles/$postid/");
		if ($arr!=false) {
			$delcnt = deleteFilesFromGetBucketCall($s3,$arr);
		} else {
			return false;
		}
	} else {
		if (($delcnt = unlinkRecursiveBothStores("ffiles/$postid"))==0) {
			return false;
		}
	}
	return $delcnt;
}

// use internally only
function deleteFilesFromGetBucketCall($s3,$arr) {
    $delcnt = 0;
    $files = [];
    foreach ($arr as $s3object) {
        $files[] = $s3object['name'];
        if (count($files)>500) {
            if ($s3->deleteObjects($GLOBALS['AWSbucket'], $files)) {
                $delcnt += count($files);
            }
            $files = [];
        }
    }
    if (count($files)>0) {
        if ($s3->deleteObjects($GLOBALS['AWSbucket'], $files)) {
            $delcnt += count($files);
        }
    }
    return $delcnt;
}

function deletealluserfiles($uid) {
	$uid = intval($uid);
	$delcnt = 0;
	if (getfilehandlertype('filehandlertype') == 's3') {
		$s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
		$arr = $s3->getBucket($GLOBALS['AWSbucket'],"ufiles/$uid/");
		if ($arr!=false) {
            $delcnt = deleteFilesFromGetBucketCall($s3,$arr);
		} else {
			return false;
		}
	} else {
		if (($delcnt = unlinkRecursiveBothStores("ufiles/$uid"))==0) {
			return false;
		}
	}
	return $delcnt;
}

function getfilesize($type, $key) {
    if ($type=='cfile') {
        if (getfilehandlertype('filehandlertypecfiles') == 's3') {
			$s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
			return $s3->getObjectInfo($GLOBALS['AWSbucket'], 'cfiles/'.$key, true)['size'];
		} else {
			$base = rtrim(dirname(dirname(__FILE__)), '/\\').'/course/files/';
			return filesize($base.$key);
		}
    } else {
        if (getfilehandlertype('filehandlertype') == 's3') {
			$s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
			return $s3->getObjectInfo($GLOBALS['AWSbucket'], $key, true)['size'];
		} else {
			$path = getlocalprivfilepath($key);
			return $path === false ? false : filesize($path);
		}
    }
}

function doesfileexist($type,$key) {
	if ($type=='cfile') {
		if (getfilehandlertype('filehandlertypecfiles') == 's3') {
			$s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
			return $s3->getObjectInfo($GLOBALS['AWSbucket'], 'cfiles/'.$key, false);
		} else {
			$base = rtrim(dirname(dirname(__FILE__)), '/\\').'/course/files/';
			return file_exists($base.$key);
		}
	} else if ($type=='graphimg') {
		if (getfilehandlertype('filehandlertypecfiles') == 's3') {
			$s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
			return $s3->getObjectInfo($GLOBALS['AWSbucket'], 'gimgs/'.$key, false);
		} else {
			$base = rtrim(dirname(dirname(__FILE__)), '/\\').'/filter/graph/imgs/';
			return file_exists($base.$key);
		}
	} else {
		if (getfilehandlertype('filehandlertype') == 's3') {
			$s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
			return $s3->getObjectInfo($GLOBALS['AWSbucket'], $key, false);
		} else {
			return getlocalprivfilepath($key) !== false;
		}
	}
}

function copycoursefile($key,$dest) {
	if (getfilehandlertype('filehandlertypecfiles') == 's3') {
		$s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
		$s3->getObject($GLOBALS['AWSbucket'], 'cfiles/'.$key, $dest);
	} else {
		$base = rtrim(dirname(dirname(__FILE__)), '/\\').'/course/files/';
		copy($base.$key, $dest);
	}
}
function copyqimage($key,$dest) {
	if (getfilehandlertype('filehandlertypecfiles') == 's3') {
		$s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
		$s3->getObject($GLOBALS['AWSbucket'], 'qimages/'.$key, $dest);
	} else {
		$base = rtrim(dirname(dirname(__FILE__)), '/\\').'/assessment/qimages/';
		copy($base.$key, $dest);
	}
}

function getuserfileurl($key) {
	global $urlmode,$imasroot;
	$key = Sanitize::rawurlencodePath($key);
	if (getfilehandlertype('filehandlertype') == 's3') {
		return getS3endpoint($key) . "/$key";
	} else {
		return "$imasroot/filestore/$key";
	}
}
/**
 * Signed getfile.php URL for a private user file (ufiles/, ffiles/, adata/)
 * Call only after verifying the viewer is allowed to see the file.
 * @param string $mode 'user' (signed for current user), 'public' (public pages), 'perm' (permanent)
 */
function getprivfileurl($key, $mode = 'user', $abs = false) {
	global $imasroot, $userid;
	$base = $abs ? $GLOBALS['basesiteurl'] : $imasroot;
	return filesig_signedurl($key, $mode, $base, ($mode === 'user' || $mode === 'sandbox') ? intval($userid ?? 0) : 0);
}
/**
 * For HTML going into a question sandbox frame, which has no session:
 * re-sign the viewer's getfile.php URLs (pre-signed or user-signed) with
 * short-lived sandbox signatures, which getfile.php accepts without one.
 * Public pages' URLs are already session-less, and are left alone.
 */
function sandboxfileurls($html) {
	global $imasroot, $userid, $ispublic;
	if (strpos($html, 'getfile.php?') === false || !empty($ispublic) || empty($userid)) {
		return $html;
	}
	try {
		$html = filesig_presignhtml($html, $imasroot, intval($userid));
		return filesig_rewritehtml($html, 'sandbox', $imasroot, intval($userid));
	} catch (RuntimeException $e) {
		error_log($e->getMessage());
	}
	return $html;
}
/**
 * Reverse of signfileurls(): convert validly signed getfile.php URLs back to the
 * stored pre-signed form (for incoming HTML round-tripped through an editor).
 */
function unsignfileurls($html) {
	global $imasroot, $userid;
	if (strpos($html, 'getfile.php?') === false) {
		return $html;
	}
	try {
		return filesig_presignhtml($html, $imasroot, intval($userid ?? 0));
	} catch (RuntimeException $e) {
		error_log($e->getMessage());
	}
	return $html;
}
/**
 * Convert pre-signed getfile.php URLs in HTML to permanent absolute links, for
 * course export where the files are not bundled.  Only use on content from the exported course.
 */
function signfileurlsperm($html) {
	if (strpos($html, 'getfile.php?') === false) {
		return $html;
	}
	try {
		return filesig_rewritehtml($html, 'perm', $GLOBALS['basesiteurl']);
	} catch (RuntimeException $e) {
		error_log($e->getMessage());
	}
	return $html;
}
/**
 * URL stored in text-editor HTML for a private upload.  filter() converts to a signed URL on display.
 */
function getprivfilepresignedurl($key) {
	global $imasroot;
	return filesig_presignedurl($key, $imasroot);
}
/**
 * URL to hand back to the text editor after an upload/pick of a private file.
 * Signed for the current user so images preview and file links can be opened while
 * editing.  The signed URL is converted back to pre-signed form when the content is saved.
 */
/**
 * Is a stored file publicly readable?  On S3 this costs a request to read the ACL.
 */
function fileispublic($key) {
	if (getfilehandlertype('filehandlertype') == 's3') {
		$s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
		$acp = $s3->getAccessControlPolicy($GLOBALS['AWSbucket'], $key);
		if ($acp === false || empty($acp['acl'])) {
			return false;
		}
		foreach ($acp['acl'] as $g) {
			if ($g['type'] == 'Group' && $g['uri'] == 'http://acs.amazonaws.com/groups/global/AllUsers' &&
				in_array($g['permission'], ['READ', 'FULL_CONTROL'])
			) {
				return true;
			}
		}
		return false;
	}
	// matches getuserfiles(): the private store wins if a file is in both
	return !is_file(getlocalstorebase("private") . $key) && is_file(getlocalstorebase("public") . $key);
}
function geteditorfileurl($key) {
	return getprivfileurl($key);
}
/**
 * Convert pre-signed getfile.php URLs in HTML to signed ones for the current viewer.
 * Called by filter(). Public (unsigned) URLs are left alone.
 */
function signfileurls($html) {
	global $imasroot, $userid, $ispublic;
	if (strpos($html, 'getfile.php?') === false) {
		return $html;
	}
	try {
		if (!empty($ispublic)) {
			return filesig_rewritehtml($html, 'public', $imasroot);
		} else if (!empty($userid)) {
			return filesig_rewritehtml($html, 'user', $imasroot, intval($userid));
		}
	} catch (RuntimeException $e) {
		error_log($e->getMessage());
	}
	return $html;
}

/**
 * Should a text-editor upload be stored publicly?
 * Public is a privilege granted by the server, never requested by the client:
 *  1. $token is a server-issued upload-context token for this user, unexpired, and
 *  2. the user is currently a teacher of the course the token is scoped to.
 * Anything else (missing/forged/expired token, errors) means private.
 */
function editoruploadispublic($token) {
	global $DBH, $userid, $myrights;
	if (empty($token) || empty($userid) || !is_string($token)) {
		return false;
	}
	try {
		$ctx = filesig_verifyctxtoken($token, $userid);
	} catch (RuntimeException $e) {
		return false;
	}
	if ($ctx === false) {
		return false;
	}
	if ($ctx[0] === 'question') {
		// question editor (moddataset/modtutorialq): same rights those pages require
		return ($ctx[1] === 0 && !empty($myrights) && $myrights >= 20);
	}
	if ($ctx[0] !== 'coursepage' || $ctx[1] < 1) {
		return false;
	}
	$stm = $DBH->prepare("SELECT 1 FROM imas_teachers WHERE userid=:userid AND courseid=:courseid");
	$stm->execute(array(':userid'=>intval($userid), ':courseid'=>$ctx[1]));
	return ($stm->fetchColumn() !== false);
}

/**
 * Is a text-editor upload happening inside an assessment?  Assessment uploads are stored
 * private under ufiles/$userid/afiles/$aid/, which no other upload/delete path can touch, so
 * the student can't later overwrite or delete work they've submitted (other than removing
 * a file from within the same assessment, see deleteassessuserfile()).
 * @return array [status, aid]. status is 'valid' for a good assess token, 'expired' for a
 *   correctly signed but expired one (callers must refuse the upload rather than store it
 *   unprotected), or '' (aid 0) if not an assessment token.
 */
function editoruploadassessstatus($token) {
	global $userid;
	if (empty($token) || empty($userid) || !is_string($token)) {
		return ['', 0];
	}
	try {
		$ctx = filesig_verifyctxtoken($token, $userid, null, true);
		if ($ctx === false || $ctx[0] !== 'assess' || $ctx[1] < 1) {
			return ['', 0];
		}
		$valid = (filesig_verifyctxtoken($token, $userid) !== false);
		return [$valid ? 'valid' : 'expired', $ctx[1]];
	} catch (RuntimeException $e) {
		return ['', 0];
	}
}

/**
 * Delete a file uploaded within an assessment (key ufiles/$uid/afiles/$aid/name)
 * @return bool success
 */
function deleteassessuserfile($uid, $aid, $file) {
	$safeFilename = Sanitize::sanitizeFilenameAndCheckBlacklist($file);
	if ($safeFilename === '' || $safeFilename !== $file || intval($uid) < 1 || intval($aid) < 1) {
		return false;
	}
	$key = "ufiles/".intval($uid)."/afiles/".intval($aid)."/$safeFilename";
	if (filesig_validkey($key) === false) {
		return false;
	}
	if (getfilehandlertype('filehandlertype') == 's3') {
		$s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
		return (bool) $s3->deleteObject($GLOBALS['AWSbucket'],$key);
	}
	return unlinklocaluserfile($key);
}

/**
 * Delete a user file (key like ufiles/1/a.png) from whichever local store holds it
 */
function unlinklocaluserfile($key) {
	if (filesig_validkey($key) === false) {
		return false;
	}
	$deleted = false;
	foreach (getlocalstorebases() as $base) {
		if (@unlink($base.$key)) {
			$deleted = true;
			recursiveRmdir(dirname($base.$key));
		}
	}
	return $deleted;
}
// remove a directory (e.g. adata/12) from both local stores; returns count of files deleted
function unlinkRecursiveBothStores($subdir) {
	$cnt = 0;
	foreach (getlocalstorebases() as $base) {
		$cnt += intval(unlinkRecursive(rtrim($base, '/').'/'.$subdir, true));
	}
	return $cnt;
}
function getprivatefileurl($key,$exp=7200) {
    global $imasroot;
    $rawkey = $key;
    $key = Sanitize::rawurlencodePath($key);
	if (getfilehandlertype('filehandlertype') == 's3') {
		$s3 = new S3($GLOBALS['AWSkey'],$GLOBALS['AWSsecret']);
		return $s3->queryStringGet($GLOBALS['AWSbucket'],$key,$exp);
	} else if (is_file(getlocalstorebase('private').$rawkey) && filesig_validkey($rawkey) !== false) {
		return getprivfileurl($rawkey);
	} else {
		return $imasroot.'/filestore/'.$key;
	}
}
function getfopenloc($key) {
	global $urlmode,$imasroot;
	$key = Sanitize::rawurlencodePath($key);
	if (getfilehandlertype('filehandlertype') == 's3') {
		return getS3endpoint($key) . "/$key";
	} else {
		return "../filestore/$key";
	}
}
function getcoursefileurl($key,$abs=false,$ver=0) {
	global $urlmode,$imasroot;
	$st = substr($key,0,6);
	if ($st == 'http:/' || $st=='https:') {
		return $key;
	} else if (getfilehandlertype('filehandlertypecfiles') == 's3') {
		return getS3endpoint($key) . "/cfiles/$key" . ($ver > 0 ? '?v=' . intval($ver) : '');
	} else {
		$key = Sanitize::rawurlencodePath($key);  //shouldn't be needed since filenames sanitized, but better to be safe
		$vstr = ($ver > 0) ? '?v=' . intval($ver) : ''; //cache-busting for overwritten files
		if ($abs==true) {
			return $GLOBALS['basesiteurl'] . "/course/files/$key$vstr";
		} else {
			return "$imasroot/course/files/$key$vstr";
		}
	}
}
function getqimageurl($key,$abs=false) {
	global $urlmode,$imasroot;
	if (substr($key,0,4)=='http') {
		return $key;
	}
	$key = Sanitize::rawurlencodePath($key);
	if (getfilehandlertype('filehandlertypecfiles') == 's3') {
		return getS3endpoint($key) . "/qimages/$key";
	} else {
		if ($abs==true) {
			return $GLOBALS['basesiteurl'] . "/assessment/qimages/$key";
		} else {
			return "$imasroot/assessment/qimages/$key";
		}
	}
}
function mkdir_recursive($pathname, $mode=0777)
{
    is_dir(dirname($pathname)) || mkdir_recursive(dirname($pathname), $mode);
    return is_dir($pathname) || @mkdir($pathname, $mode);
}
function recursiveRmdir($dir) {
	if (basename($dir)=='adata' || basename($dir)=='ufiles' || basename($dir)=='files') { return;}
	if (@rmdir($dir)) {
		recursiveRmdir(dirname($dir));
	}
}
function unlinkRecursive($dir, $deleteRootToo) {
    $cnt = 0;
    if(!$dh = @opendir($dir))  {
        return;
    }
    while (false !== ($obj = readdir($dh)))  {
        if($obj == '.' || $obj == '..')  {
            continue;
        }
	if (is_file($dir . '/' . $obj)) {
		if (@unlink($dir . '/' . $obj)) {
			$cnt++;
		}
	} else if (is_dir($dir . '/' . $obj)) {
		$cnt += unlinkRecursive($dir.'/'.$obj, true);
	}
    }
    closedir($dh);

    if ($deleteRootToo) {
        @rmdir($dir);
    }
    return $cnt;
}


?>
