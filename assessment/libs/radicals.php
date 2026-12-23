<?php
//A collection of functions for working with radicals
//reduceradicalfrac3 added 10/7/24
//Version 3 Nov 27 2017

global $allowedmacros;
array_push($allowedmacros,"reduceradical","reduceradicalfrac","reduceradicalfrac2",
  "reduceradicalfrac3","reducequadraticform");

//reduceradical(inside,[root,format])
//given the inside of a radical, reduces it to Aroot(B)
//inside: inside of the radical.
//root: root of radical.  Default is 2 (sqrt)
//format: default is "string", which returns "4sqrt(5)"
//                   "disp", returns the string wrapped in backticks for display
//                   "parts", returns an array of the parts:  array(4,5)
function reduceradical($in,$root=2,$format="string") {
	if (!is_numeric($in) || !is_finite($in) || !is_numeric($root) || !is_finite($root)) {
		echo 'inputs to reduceradical must be integers';
		return;
	}
	$rootwasstr = is_string($root);
	$in = (int)round($in);
	$root = (int)round($root);
	$err = false;
	if (abs($in) > 1E10) {
		if ($GLOBALS['myrights'] > 10) {
			echo 'Input to reduceradical was too large';
		}
		$err = true;
	} else if ($root==0) {
		if ($rootwasstr) {
			echo "can't provide a string as the root value - check your parameters";
		} else {
			echo "can't take the zero'th root";
		}
		$err = true;
	} else if ($root < 0) {
		echo "can't handle negative roots";
		$err = true;
	} else if ($in < 0 && $root%2==0 && $root>3) {
        echo "can't handle higher even roots of negative values";
		$err = true;
    }

	if ($err) {
		if ($format=='string' || $format=='disp') {
			if ($root==2) {
				$outstr = "sqrt($in)";
			} else {
				$outstr = "root($root)($in)";
			}
			if ($format=='disp') {
				return '`'.$outstr.'`';
			} else {
				return $outstr;
			}
		} else {
			return [1,$in];
		}
	}

    $iscomplex = false;
    $sign = '';
	if ($in<0) {
        if ($root == 2) {
            $iscomplex = true;
        } else {
            $sign = '-';
        }
	} 

	$in = abs($in);
	$out = 1;
	if ($root == 1) {
		$out = $in;
		$in = 1;
	} else {
		$max = pow($in,1/$root);

		$i = 2;
		while ($i<=$max && $in>1) {
			if ($in%(pow($i,$root))==0) {
				$out *= $i;
				$in /= pow($i,$root);
				$max /= $i; 
			} else {
				$i += ($i>2)?2:1;
			}
		}
	}

	if ($format=='string' || $format=='disp') {
		$outstr = '';
		if ($format=='disp') {
			$outstr .= '`';
		}
		$outstr .= $sign;
		if ($out>1 || ($in==1 && !$iscomplex)) {
			$outstr .= $out;
		} else if ($in == 0) {
			$outstr .= '0';
		}
		if ($in>1) {
			if ($root==2) {
				$outstr .= "sqrt($in)";
			} else {
				$outstr .= "root($root)($in)";
			}
        }
        if ($iscomplex) {
            $outstr .= 'i';
        }
		if ($format=='disp') {
			$outstr .= '`';
		}
		return $outstr;
	} else {
		if ($sign=='-') {$out *= -1;}
		return array($out,$in*($iscomplex?-1:1));
	}
}

//reduceradicalfrac(wholenum,rootnum,denom,[root,format])
//given (wholenum*root(rootnum))/denom, reduces the root then the fraction
//root: root of radical.  Default is 2 (sqrt)
//format: default is "string", which returns "4sqrt(5)/2"
//                   "disp", returns the string wrapped in backticks for display
//                   "parts", returns an array of the parts:  array(4,5,2)
function reduceradicalfrac($n,$rootnum,$d,$root=2,$format="string") {
	if (!is_numeric($n) || !is_finite($n) || !is_numeric($rootnum) || !is_finite($rootnum) ||
		!is_numeric($d) || !is_finite($d) || !is_numeric($root) || !is_finite($root)) {
		echo 'inputs to reduceradicalfrac must be integers';
		return 0;
	}
	if (abs($rootnum) > 10000000) {
		if ($GLOBALS['myrights'] > 10) {
			echo 'Input to reduceradicalfrac was too large';
		}
		return;
    } else if ($rootnum < 0 && $root%2==0 && $root>3) {
        echo "can't handle higher even roots of negative values";
		return;
    }
    if ($rootnum < 0 && $root == 2) {
        $iscomplex = true;
        $rootnum = abs($rootnum);
    } else {
        $iscomplex = false;
    }
	$n = intval($n);
	$rootnum = intval($rootnum);
    $d = intval($d);
	$root = (int)round($root);
	if ($root <= 0 || $d == 0) {
		echo 'invalid root or denominator in reduceradicalfrac';
		return 0;
	}
	list($rootA,$in) = reduceradical($rootnum,$root,"parts");
	$n *= $rootA;
	$g = gcd($n,$d);
	$n = $n/$g;
	$d = $d/$g;
	if ($d<0) {
		$n = $n*-1;
		$d = $d*-1;
	}
	if ($format=='string' || $format=='disp') {
        if ($n==0 || $rootnum==0) {
            return 0;
        }
		$outstr = '';
		if ($format=='disp') {
			$outstr .= '`';
		}
		if ($n<0) {
			$outstr .= '-';
			$n *= -1;
		}
		if ($d>1) {
			$outstr .= '(';
		}
		if (abs($n)!=1 || ($in==1 && !$iscomplex)) {  //  3root(2) or 1root(1)
			$outstr .= $n;
		} else if ($n==-1) {
			$outstr .= '-';
		}
		if ($in>1) {
			if ($root==2) {
				$outstr .= "sqrt($in)";
			} else {
				$outstr .= "root($root)($in)";
			}
        }
        if ($iscomplex && $n!=0) {
            $outstr .= 'i';
        }
		if ($d>1) {
			$outstr .= ")/$d";
		}
		if ($format=='disp') {
			$outstr .= '`';
		}
		return $outstr;
	} else {
		return array($n,$in,$d);
	}
}

//reduceradicalfrac2(num,wholedenom,rootnum,[rationalize,root,format])
//given num/(wholedenom*root(rootnum)), reduces the root then the fraction
//rationalize: rationalize the denominator. Default is false.
//root: root of radical.  Default is 2 (sqrt)
//format: default is "string", which returns "2/(3sqrt(5))"
//                   "disp", returns the string wrapped in backticks for display
//                   "parts", returns an array of the parts:  array(2,3,5)
function reduceradicalfrac2($n,$d,$rootdenom,$rat=false,$root=2,$format="string") {
	if (!is_numeric($n) || !is_finite($n) || !is_numeric($d) || !is_finite($d) ||
		!is_numeric($rootdenom) || !is_finite($rootdenom) || !is_numeric($root) || !is_finite($root)) {
		echo 'inputs to reduceradicalfrac2 must be integers';
		return '';
	}
	if (abs($rootdenom) > 1E10) {
		if ($GLOBALS['myrights'] > 10) {
			echo 'Input to reduceradicalfrac2 was too large';
		}
		return '';
	}
	if ($rat==true) {
		return reduceradicalfrac($n, pow($rootdenom, $root-1), $d*$rootdenom, $root, $format);
	}
	list($rootA,$in) = reduceradical($rootdenom,$root,"parts");
	$d *= $rootA;
	$g = gcd($n,$d);
	$n = $n/$g;
	$d = $d/$g;
	if ($d<0) {
		$n = $n*-1;
		$d = $d*-1;
	}
	if ($format=='string' || $format=='disp') {
		$outstr = '';
		if ($format=='disp') {
			$outstr .= '`';
		}

		$outstr .= $n;
		if ($d>1 || $in>1) {
			$outstr .= '/';
			if ($d>1 && $in>1) {
				$outstr .= '(';
			}
			if ($d>1) {
				$outstr .= $d;
			}
			if ($in>1) {
				if ($root==2) {
					$outstr .= "sqrt($in)";
				} else {
					$outstr .= "root($root)($in)";
				}
			}
			if ($d>1 && $in>1) {
				$outstr .= ')';
			}
		}

		if ($format=='disp') {
			$outstr .= '`';
		}
		return $outstr;
	} else {
		return array($n,$d,$in);
	}
}

//reduceradicalfrac3(wholenum,rootnum, wholedenom,rootdenom, [rationalize,rootn,rootd,format])
//given (wholenum*root(rootnum))/(wholedenom*root(rootdenom)), reduces the root then the fraction
//rationalize: rationalize the denominator. Default is false.
//rootn: root of numerator radical.  Default is 2 (sqrt)
//rootd: root of denominator radical. Default is 2 (sqrt)
//format: default is "string", which returns something like "(2sqrt(3))/5" or "2/3 sqrt(1/2)" or "3/(2 sqrt(5))"
//                   "disp", returns the string wrapped in backticks for display
//                   "parts", returns an array of the reduced parts [wholenum,rootnum,wholedenom,rootdenom,root]
function reduceradicalfrac3($n,$rootnum,$d,$rootdenom,$rat=false,$rootn=2,$rootd=2,$format="string") {
	if (!is_numeric($rootn) || !is_finite($rootn) || !is_numeric($rootd) || !is_finite($rootd) ||
		!is_numeric($rootnum) || !is_finite($rootnum) || !is_numeric($rootdenom) || !is_finite($rootdenom) ||
		!is_numeric($n) || !is_finite($n) || !is_numeric($d) || !is_finite($d)) {
		echo 'inputs to reduceradicalfrac3 must be integers';
		return 0;
	}
	$rootn = (int)round($rootn);
	$rootd = (int)round($rootd);
	if ($rootn <= 0 || $rootd <= 0 || $d == 0 || $rootdenom == 0) {
		echo 'invalid root or denominator in reduceradicalfrac3';
		return 0;
	}
	if ($rootn == $rootd) {
        $root = $rootn;
    } else { // give common root
        $root = lcm($rootn,$rootd);
        $rootnum = pow($rootnum, $root/$rootn);
        $rootdenom = pow($rootdenom, $root/$rootd);
    }
    if (!is_finite($rootnum) || !is_finite($rootdenom) || abs($rootnum) > 1E10 || abs($rootdenom) > 1E10) {
        echo 'Input to reduceradicalfrac3 was too large';
        return 0;
    }
    if ($rat) {
        $d *= $rootdenom;
        $rootnum *= pow($rootdenom, $root-1);
        $rootdenom = 1;
    }
    $g = gcd($rootnum,$rootdenom);
    $rootnum /= $g;
    $rootdenom /= $g;
	list($outA,$inA) = reduceradical($rootnum,$root,"parts");
    list($outB,$inB) = reduceradical($rootdenom,$root,"parts");
	$n *= $outA;
    $d *= $outB;
	$g = gcd($n,$d);
	$n = $n/$g;
	$d = $d/$g;
	if ($d<0) {
		$n = $n*-1;
		$d = $d*-1;
	}
	if ($format=='string' || $format=='disp') {
		$outstr = '';
		if ($format=='disp') {
			$outstr .= '`';
		}
        if ($inA > 1 && $inB > 1) {
            if ($n != 1 || $d > 1) {
                $outstr .= $n;
            }
            if ($d > 1) {
                $outstr .= '/' . $d;
            }
            if ($root == 2) {
                $outstr .= "sqrt($inA/$inB)";
            } else {
                $outstr .= "root($root)($inA/$inB)";
            }
        } else {
            if ($n != 1 && $inA > 1 && ($d > 1 || $inB > 1)) { // need extra parens around num
                $outstr .= '(';
            }
            if ($n != 1 || $inA == 1) {
                $outstr .= $n;
            }
            if ($inA > 1) {
                if ($root == 2) {
                    $outstr .= "sqrt($inA)";
                } else {
                    $outstr .= "root($root)($inA)";
                }
            }
            if ($n != 1 && $inA > 1 && ($d > 1 || $inB > 1)) { // need extra parens around num
                $outstr .= ')';
            }
            if ($d > 1 || $inB > 1) {
                $outstr .= '/';
                if ($d > 1 && $inB > 1) { // need extra parens around denom
                    $outstr .= '(';
                }
                if ($d > 1) {
                    $outstr .= $d;
                }
                if ($inB > 1) {
                    if ($root == 2) {
                        $outstr .= "sqrt($inB)";
                    } else {
                        $outstr .= "root($root)($inB)";
                    }
                }
                if ($d > 1 && $inB > 1) { // need extra parens around denom
                    $outstr .= ')';
                }
            }
        }

		if ($format=='disp') {
			$outstr .= '`';
		}
		return $outstr;
	} else {
		return array($n,$inA,$d,$inB,$root);
	}
}


//reducequadraticform(a,b,c,d,[format])
//given (a+bsqrt(c))/d, reduces the root then the fraction
//format: default is "string", which returns "(1+4sqrt(5))/2"
//                   "disp", returns the string wrapped in backticks for display
//                   "parts", returns an array of the parts:  array(1,4,5,2)
function reducequadraticform($a,$n,$rootnum,$d,$format="string") {
	if ($rootnum<0) {
		$iscomplex = true;
		$rootnum = abs($rootnum);
	} else {
		$iscomplex = false;
	}
	if ($n == 0 || $rootnum == 0) {
		$n = 0;
		$rootnum = 0;
	}
	$root = 2;
	//reduce to (a+n sqrt(in))/d
	list($rootA,$in) = reduceradical($rootnum,$root,"parts");
	$n *= $rootA;
	if ($in==1 && !$iscomplex) {
		$a += $n;
		$n = 0;
	} else if ($in == 0) {
        $n = 0;
    }
	$gr = gcd($n,$d);
	$gw = gcd($a,$d);
	$g = gcd($gr,$gw); //gcd of a,n, and d
	$a = $a/$g;
	$n = $n/$g;
	$d = $d/$g;
	if ($d<0) {
		$a = $a*-1;
		$n = $n*-1;
		$d = $d*-1;
	}

	if ($format=='parts') {
		return array($a, $n, $in*($iscomplex?-1:1), $d);
	}
	$outstr = '';
	if ($format=='disp') {
		$outstr .= '`';
	}
	if ($d>1 && (($a != 0 && $n != 0) || ($n !=0 && abs($n) != 1))) {
		$outstr .= '(';
	}
	if ($a != 0 || $n == 0) {
		$outstr .= $a;
		if ($n>0) {
			$outstr .= '+';
		} else {
		//	$outstr .= '-';
		}
	}
	if ((abs($n)!=1 || $in==1) && $n!=0) {  //  3root(2) or 1root(1)
		$outstr .= $n;
	} else if ($n==-1) {
		$outstr .= '-';
	}
	if ($in>1 && $n!=0) {
		$outstr .= "sqrt($in)";
	}
	if ($iscomplex) {
		$outstr .= "i";
	}
	if ($d>1) {
        if (($a != 0 && $n != 0) || ($n != 0 && abs($n) != 1)) {
            $outstr .= ')';
        }
		$outstr .= "/$d";
	}
	if ($format=='disp') {
		$outstr .= '`';
	}
	return $outstr;
}


?>
