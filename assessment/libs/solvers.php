<?php
//Some solving algorithms.  Version 1.1 March 25, 2014
//You should ALMOST NEVER need to use these - in most cases it is better
//to construct an equation from a known solution

global $allowedmacros;
array_push($allowedmacros, "discretenewtons", "bisectionsolve");

//bisectionsolve(function, xmin, xmax)
//applies bisection to find a root of hte function on the interval [xmin, xmax]
//this function only works if there is exactly one root in the interval.
function bisectionsolve($func, $xmin, $xmax) {
	if (!is_numeric($xmin) || !is_finite($xmin) || !is_numeric($xmax) || !is_finite($xmax) || $xmin >= $xmax) {
		echo "error: need $xmin < $xmax";
		return null;
	}
	$left = (float)$xmin;  $right = (float)$xmax;

	$f = makeMathFunction(makepretty($func), 'x');
	if ($f === false) {
		return null;
	}
	$fleft = $f(['x'=>$left]);
	if ($fleft*$f(['x'=>$right])>0) {
		echo "error: function is same sign at both endpoints";
		return null;
	}

	$iter = 0;
	do {
		$x = ($left + $right)/2;
		if ($x == $left || $x == $right) {
			break;
		}
		$y = $f(['x'=>$x]);
		if (is_nan($y)) {
			return null;
		}
		if ($fleft*$y>0) { //same sign as fleft - $x becomes new left
			$left = $x;
		} else {
			$right = $x;
		}
		$iter++;
	} while (abs($left - $right)>1e-7 && $iter < 200);

	return $x;
}

//discretenewtons(function,xmin,xmax,[guess])
//applies a discrete form of Newton's method to find a root of the function
//on the interval [xmin,xmax].  Starts at midpoint of interval, or at guess if
//provided.  If method fails to converge, or converges outside interval, the
//method returns null.  Make sure function uses the variable x
function discretenewtons($func,$xmin,$xmax,$guess=null) {
	if (!is_numeric($xmin) || !is_numeric($xmax)) {
		return null;
	}
	$func = makeMathFunction(makepretty($func), 'x');
	if ($func === false) {
		return null;
	}
	if ($guess===null || !is_numeric($guess)) {
		$guess = ($xmin+$xmax)/2;
	}
    if ($xmin==$xmax) {
        return $xmin;
    }
	$cnt = 0;
	$eps = 1e-7;
	$x = $guess;
	$curx = $guess;
	$dx = min(($xmax-$xmin)/100,.001);
	if ($dx == 0) {
		return null;
	}
	$y = $func(['x'=>$x]);
	while (is_numeric($y) && is_finite($y) && abs($y)>$eps && $cnt<20) {
		$x = $curx + $dx;
		$ny = $func(['x'=>$x]);
		if (!is_numeric($ny) || !is_finite($ny)) {
			return null;
		}
		$m = ($ny - $y)/$dx;
		if ($m == 0 || !is_finite($m)) {
			return null;
		}
		$curx = $curx - $y/$m;
		$x = $curx;
		$y = $func(['x'=>$x]);
		$cnt++;
	}
	if (!is_numeric($y) || !is_finite($y)) {
		return null;
	}
	//echo "N cnt: $cnt. ";

	if ($cnt==20) {
		if ($x>$xmax || $x<$xmin) {
			echo "Newton's did not converge within interval";
		} else {
			echo "Newton's did not acheive good accuracy";
		}
		return null;
	} else {
		if ($x>$xmax || $x<$xmin) {
			echo "Newton's did not converge within interval";
			return null;
		} else {
			return $curx;
		}
	}

}

?>
