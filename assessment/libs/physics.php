<?php
global $allowedmacros;
array_push($allowedmacros,"scorePhysicsAnswer","getPhysicsBarHeights","getN2Answers","getN2ShowAnswers","getN2VariableList","getN2Legends","chargeDiagramElectroscope1","chargeDiagramElectroscope2","chargeDiagramSphere","chargeDiagramTwoSpheres","chargeDiagramCompoundObject","barGraphGeneric","barGraphMomentum","barGraphEnergy","barGraphAngMomentum","fbd","n2","fbdExtended","n2ExtendedPart1","n2ExtendedPart2","ballOnTrack","graphsAndTracksI","graphsAndTracksII","pulleys","balance","volumeDisplacement","currentPotentialDiagrams","resistorPuzzleCircuit","capacitorPuzzleCircuit","electricAndMagneticFields","electricAndMagneticForces","electricAndMagneticFieldsQualitative","rightHandRule");

function scorePhysicsAnswer($p,$stuAns){
	if ($stuAns==null) {return "false";}
	if (stringpos('"status":true',$stuAns)!=-1){
		return $stuAns;
	} else {
		return "false";
	}	
}

function getPhysicsBarHeights($p,$stuAns){
	$returnArray=[];
	$pos=0;
	for ($partNum=0;$partNum<3;$partNum++){
		$y=[];
		$pos=strpos($stuAns,"y",$pos);
		$endPos=strpos($stuAns,"}]",$pos);
	  	while ($pos!==false && $pos<$endPos){
			$pos1=strpos($stuAns,"}",$pos);
			$len=$pos1-$pos-3;
			$y[]=substr($stuAns,$pos+3,$len);
			$pos=strpos($stuAns,"y",$pos1);
	  	}
		$returnArray[]=$y;
	}
	return $returnArray;
}

function getN2Answers($p,$opts,$stuAns){
	$n2Pos=stringpos('"n2Equations":',$stuAns)+15;
	$n2Array=substr($stuAns,$n2Pos);
	$n2Pos=stringpos("]",$n2Array);
	$n2Array=substr($n2Array,0,$n2Pos);
	$n2Array=str_replace("||","=",$n2Array);
	//echo $n2Array;
	$n2Array=explode(",", $n2Array);
	$n2EquationFlags=listtoarray(substr($opts['n2EquationFlags'][$p],1,stringlen($opts['n2EquationFlags'][$p])-2));
	$n2PartNum=$opts['questionN2PartNum'][$p];
	$max=count($n2Array);
	$returnArray=[];
	for ($i=0;$i<$max;$i++){
		if ($n2EquationFlags[$i]=='true'){
			$returnArray[$n2PartNum]=$n2Array[$i];
			$n2PartNum++;
		}
	}
	return $returnArray;
}

function getN2ShowAnswers($p,$opts,$stuAns){
	$n2SPos=stringpos('"n2Show":',$stuAns)+10;
	$n2SArray=substr($stuAns,$n2SPos);
	$n2SPos=stringpos("]",$n2SArray);
	$n2SArray=substr($n2SArray,0,$n2SPos);
	$n2SArray=str_replace("||","=",$n2SArray);
	$n2SArray=str_replace('"','',$n2SArray);
	$n2SArray=explode(",", $n2SArray);
	$n2EquationFlags=listtoarray(substr($opts['n2EquationFlags'][$p],1,stringlen($opts['n2EquationFlags'][$p])-2));
	$n2PartNum=$opts['questionN2PartNum'][$p];
	$max=count($n2SArray);
	for ($i=0;$i<$max;$i++){
		if ($n2EquationFlags[$i]=='true'){
			$returnArray[$n2PartNum]=$n2SArray[$i];
			$n2PartNum++;
		}
	}
	return $returnArray;
}

function getN2Legends($p,$opts,$stuAns){
	$start=stringpos('"legends"',$stuAns)+11;
	$legendString=substr($stuAns,$start);
	$end=stringpos("]",$legendString);
	$legendString=substr($legendString,0,$end);
	$legendString=str_replace('"','',$legendString);
	$legends=explode(",",$legendString);
	$shapes=json_decode($opts['shapes'][$p],true);
	for ($shapeNum=0;$shapeNum<count($shapes);$shapeNum++){
		$defaultLegend=$shapes[$shapeNum]['legend'];
		if (count($legends)<($shapeNum+1) || $legends[$shapeNum]=="null" || $legends[$shapeNum]==""){
  			$legends[$shapeNum]=$defaultLegend;
		}
		//echo "shapeNum=".$shapeNum." legends[shapeNum]=".$legends[$shapeNum]."<br>";
	}
	return $legends;
}

function getN2VariableList($p,$stuAns){
	$variableListPos=stringpos('"variableList":',$stuAns)+16;
	$variableList=substr($stuAns,$variableListPos);
	$variableListPos=stringpos('"',$variableList);
	$variableList=substr($variableList,0,$variableListPos);	
	return $variableList;
}

function chargeDiagramElectroscope1($questionNum,$p,$opts) {	
	//Set default values and check for required parts that are missing
	if (!isset($opts["rodOrRuler"]) || !isset($opts["rodOrRuler"][$p])){
		$opts["rodOrRuler"][$p]="Rod";
	}
	if (!isset($opts["handPresent"]) || !isset($opts["handPresent"][$p])){
		$opts["handPresent"][$p]="false";
	}
	if (!isset($opts["rodPresent"]) || !isset($opts["rodPresent"][$p])){
		$opts["rodPresent"][$p]="true";
	}
	if (!isset($opts["rodCharge"]) || !isset($opts["rodCharge"][$p])){
		$opts["rodCharge"][$p]=4;
	}
	if (!isset($opts["rodLocation"]) || !isset($opts["rodLocation"][$p])){
		$opts["rodLocation"][$p]=4;
	}
	if (!isset($opts["netCharge"]) || !isset($opts["netCharge"][$p])){
		$opts["netCharge"][$p]=0;
	}
	if (!isset($opts["rodTouchesElectroscope"]) || !isset($opts["rodTouchesElectroscope"][$p])){
		$opts["rodTouchesElectroscope"][$p]="false";
	}
	if (!isset($opts["partNumComparison"]) || !isset($opts["partNumComparison"][$p])){
		$opts["partNumComparison"][$p]="null";
	}
	if (is_numeric($opts["partNumComparison"][$p])){
		$opts["partNumComparison"][$p]=1000*$questionNum+$opts["partNumComparison"][$p];
	}
	$qn=1000*$questionNum+$p;
	$html='<script type="text/javascript" src="https://physci.mesacc.edu/Physics/MOER/ChargeDiagram/Electroscope1UF.js">';
	$html.='</script>';
	$html.='<script type="text/javascript">';
	$html.='let questionNum='.$questionNum.';';
	$html.='let questionPartNum='.$p.';';
	$html.='let rodOrRuler="'.$opts["rodOrRuler"][$p].'";';
	$html.='let handPresent='.$opts["handPresent"][$p].';';
	$html.='let rodPresent='.$opts["rodPresent"][$p].';';

	$html.='let rodCharge='.$opts["rodCharge"][$p].';';
	$html.='let rodLocation='.$opts["rodLocation"][$p].';';
	$html.='let netCharge='.$opts["netCharge"][$p].';';
	$html.='let rodTouchesElectroscope='.$opts["rodTouchesElectroscope"][$p].';';
	$html.='let partNumComparison='.$opts["partNumComparison"][$p].';';
	$html.='var electroscope1'.$qn.'=new Electroscope1(questionNum,questionPartNum,rodOrRuler,handPresent,rodPresent,rodCharge,rodLocation,netCharge,rodTouchesElectroscope,partNumComparison);';
	$html.='</script>';
	return $html;
}

function chargeDiagramElectroscope2($questionNum,$p,$opts) {	
	//Set default values and check for required parts that are missing
	if (!isset($opts["rodOrRuler"]) || !isset($opts["rodOrRuler"][$p])){
		$opts["rodOrRuler"][$p]="Rod";
	}
	if (!isset($opts["handPresent"]) || !isset($opts["handPresent"][$p])){
		$opts["handPresent"][$p]="false";
	}
	if (!isset($opts["rodPresent"]) || !isset($opts["rodPresent"][$p])){
		$opts["rodPresent"][$p]="true";
	}
	if (!isset($opts["rodCharge"]) || !isset($opts["rodCharge"][$p])){
		$opts["rodCharge"][$p]=4;
	}
	if (!isset($opts["rodLocation"]) || !isset($opts["rodLocation"][$p])){
		$opts["rodLocation"][$p]=4;
	}
	if (!isset($opts["netCharge"]) || !isset($opts["netCharge"][$p])){
		$opts["netCharge"][$p]=0;
	}
	if (!isset($opts["rodTouchesElectroscope"]) || !isset($opts["rodTouchesElectroscope"][$p])){
		$opts["rodTouchesElectroscope"][$p]="false";
	}
	if (!isset($opts["partNumComparison"]) || !isset($opts["partNumComparison"][$p])){
		$opts["partNumComparison"][$p]="null";
	}
	if (is_numeric($opts["partNumComparison"][$p])){
		$opts["partNumComparison"][$p]=1000*$questionNum+$opts["partNumComparison"][$p];
	}
	$qn=1000*$questionNum+$p;
	$html='<script type="text/javascript" src="https://physci.mesacc.edu/Physics/MOER/ChargeDiagramAlternate/Electroscope2UF.js">';
	$html.='</script>';
	$html.='<script type="text/javascript">';
	$html.='let questionNum='.$questionNum.';';
	$html.='let questionPartNum='.$p.';';
	$html.='let rodOrRuler="'.$opts["rodOrRuler"][$p].'";';
	$html.='let handPresent='.$opts["handPresent"][$p].';';
	$html.='let rodPresent='.$opts["rodPresent"][$p].';';

	$html.='let rodCharge='.$opts["rodCharge"][$p].';';
	$html.='let rodLocation='.$opts["rodLocation"][$p].';';
	$html.='let netCharge='.$opts["netCharge"][$p].';';
	$html.='let rodTouchesElectroscope='.$opts["rodTouchesElectroscope"][$p].';';
	$html.='let partNumComparison='.$opts["partNumComparison"][$p].';';
	$html.='var electroscope2'.$qn.'=new Electroscope2(questionNum,questionPartNum,rodOrRuler,handPresent,rodPresent,rodCharge,rodLocation,netCharge,rodTouchesElectroscope,partNumComparison);';
	$html.='</script>';
	return $html;
}

function chargeDiagramSphere($questionNum,$p,$opts) {	
	//Set default values and check for required parts that are missing
	if (!isset($opts["pointChargePresent"]) || !isset($opts["pointChargePresent"][$p])){
		$opts["pointChargePresent"][$p]="false";
	}
	if (!isset($opts["pointCharge"]) || !isset($opts["pointCharge"][$p])){
		$opts["pointCharge"][$p]=1;
	}
	if (!isset($opts["pointChargeLocation"]) || !isset($opts["pointChargeLocation"][$p])){
		$opts["pointChargeLocation"][$p]="5";
	}
	if (!isset($opts["sphereCharge"]) || !isset($opts["sphereCharge"][$p])){
		$opts["sphereCharge"][$p]=6;
	}
	if (!isset($opts["partNumComparison"]) || !isset($opts["partNumComparison"][$p])){
		$opts["partNumComparison"][$p]="null";
	}
	if (is_numeric($opts["partNumComparison"][$p])){
		$opts["partNumComparison"][$p]=1000*$questionNum+$opts["partNumComparison"][$p];
	}
	$qn=1000*$questionNum+$p;
	$html='<script type="text/javascript" src="https://physci.mesacc.edu/Physics/MOER/ChargeDiagramSphere/ChargeDiagramSphereUFa.js">';
	$html.='</script>';
	$html.='<script type="text/javascript">';
	$html.='let questionNum='.$questionNum.';';
	$html.='let questionPartNum='.$p.';';
	$html.='let pointChargePresent='.$opts["pointChargePresent"][$p].';';
	$html.='let pointCharge='.$opts["pointCharge"][$p].';';

	$html.='let pointChargeLocation='.$opts["pointChargeLocation"][$p].';';
	$html.='let sphereCharge='.$opts["sphereCharge"][$p].';';
	$html.='let partNumComparison='.$opts["partNumComparison"][$p].';';
	$html.='var chargeDiagramSphere'.$qn.'=new ChargeDiagramSphere(questionNum,questionPartNum,pointChargePresent,pointCharge,pointChargeLocation,sphereCharge,partNumComparison);';
	$html.='</script>';
	return $html;
}

function chargeDiagramTwoSpheres($questionNum,$p,$opts) {	
	//Set default values and check for required parts that are missing
	if (!isset($opts["leftCharge"]) || !isset($opts["leftCharge"][$p])){
		$opts["leftCharge"][$p]=6;
	}
	if (!isset($opts["rightCharge"]) || !isset($opts["rightCharge"][$p])){
		$opts["rightCharge"][$p]=-2;
	}
	if (!isset($opts["spheresTouchFlag"]) || !isset($opts["spheresTouchFlag"][$p])){
		$opts["spheresTouchFlag"][$p]="false";
	}
	$qn=1000*$questionNum+$p;
	$html='<script type="text/javascript" src="https://physci.mesacc.edu/Physics/MOER/ChargeDiagramTwoSpheres/ChargeDiagramTwoSpheresUFa.js">';
	$html.='</script>';
	$html.='<script type="text/javascript">';
	$html.='let questionNum='.$questionNum.';';
	$html.='let questionPartNum='.$p.';';
	$html.='let leftCharge='.$opts["leftCharge"][$p].';';
	$html.='let rightCharge='.$opts["rightCharge"][$p].';';

	$html.='let spheresTouchFlag='.$opts["spheresTouchFlag"][$p].';';
	$html.='var chargeDiagramSphere'.$qn.'=new ChargeDiagramTwoSpheres(questionNum,questionPartNum,leftCharge,rightCharge,spheresTouchFlag);';
	$html.='</script>';
	return $html;
}

function chargeDiagramCompoundObject($questionNum,$p,$opts) {	
	//Set default values and check for required parts that are missing
	if (!isset($opts["netCharge"]) || !isset($opts["netCharge"][$p])){
		$opts["netCharge"][$p]=0;
	}
	$qn=1000*$questionNum+$p;
	$html='<script type="text/javascript" src="https://physci.mesacc.edu/Physics/MOER/ChargeDiagramCompoundObject/ChargeDiagramCompoundObjectUFa.js">';
	$html.='</script>';
	$html.='<script type="text/javascript">';
	$html.='let questionNum='.$questionNum.';';
	$html.='let questionPartNum='.$p.';';
	$html.='let netCharge='.$opts["netCharge"][$p].';';
	$html.='var chargeDiagramCompound'.$qn.'=new ChargeDiagramCompoundObject(questionNum,questionPartNum,netCharge);';
	$html.='</script>';
	return $html;
}

function barGraphGeneric($questionNum,$p,$opts){
	if (!isset($opts["numEo"]) || !isset($opts["numEo"][$p])){
		echo "\$opts['numEo'][".$p."] is missing.";
	}
	if (!isset($opts["numEm"]) || !isset($opts["numEm"][$p])){
		echo "\$opts['numEm'][".$p."] is missing.";
	}
	if (!isset($opts["numEf"]) || !isset($opts["numEf"][$p])){
		echo "\$opts['numEf'][".$p."] is missing.";
	}
	if (!isset($opts["eqTerms"]) || !isset($opts["eqTerms"][$p])){
		echo "\$opts['eqTerms'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["eqTerms"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['eqTerms'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["mathSymo"]) || !isset($opts["mathSymo"][$p])){
		echo "\$opts['mathSymo'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["mathSymo"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['mathSymo'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["mathSymm"]) || !isset($opts["mathSymm"][$p])){
		echo "\$opts['mathSymm'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["mathSymm"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['mathSymm'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["mathSymf"]) || !isset($opts["mathSymf"][$p])){
		echo "\$opts['mathSymf'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["mathSymf"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['mathSymf'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["includeSy"]) || !isset($opts["includeSy"][$p])){
		$opts['includeSy'][$p]="false";
	}
	if (!isset($opts["syList"]) || !isset($opts["syList"][$p])){
		$opts['syList'][$p]='[]';
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["syList"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['syList'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["barSignso"]) || !isset($opts["barSignso"][$p])){
		echo "\$opts['barSignso'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["barSignso"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['barSignso'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["barSignsm"]) || !isset($opts["barSignsm"][$p])){
		echo "\$opts['barSignsm'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["barSignsm"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['barSignsm'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["barSignsf"]) || !isset($opts["barSignsf"][$p])){
		echo "\$opts['barSignsf'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["barSignsf"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['barSignsf'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["barComparisons"]) || !isset($opts["barComparisons"][$p])){
		$opts['barComparisons'][$p]='[]';
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["barComparisons"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['barComparisons'][".$p."] contains a syntax error.";
		};
	}
	$qn=1000*$questionNum+$p;
	$html='<script type="text/javascript" src="https://physci.mesacc.edu/Physics/MOER/BarGraph/BarGraphGenericUF.js">';
	$html.='</script>';
	$html.='<script type="text/javascript">';
	$html.='let questionNum='.$questionNum.';';
	$html.='let questionPartNum='.$p.';';
	$html.='let numEo='.$opts["numEo"][$p].';';
	$html.='let numEm='.$opts["numEm"][$p].';';
	$html.='let numEf='.$opts["numEf"][$p].';';
	$html.="let eqTerms=JSON.parse('".$opts['eqTerms'][$p]."');";
	$html.="let mathSymo=JSON.parse('".$opts['mathSymo'][$p]."');";
	$html.="let mathSymm=JSON.parse('".$opts['mathSymm'][$p]."');";
	$html.="let mathSymf=JSON.parse('".$opts['mathSymf'][$p]."');";
	$html.='let includeSy='.$opts["includeSy"][$p].';';
	$html.="let syList=JSON.parse('".$opts['syList'][$p]."');";
	$html.='let barSignso='.$opts["barSignso"][$p].';';
	$html.='let barSignsm='.$opts["barSignsm"][$p].';';
	$html.='let barSignsf='.$opts["barSignsf"][$p].';';
	$html.="let barComparisons=JSON.parse('".$opts['barComparisons'][$p]."');";
	$html.='var barGraph'.$qn.'=new BarGraphGeneric(questionNum,questionPartNum,numEo,numEm,numEf,mathSymo,mathSymm,mathSymf,eqTerms,includeSy,syList,barSignso,barSignsm,barSignsf,barComparisons);';
	$html.='</script>';
	return $html;
}

function barGraphMomentum($questionNum,$p,$opts){
	if (!isset($opts["positiveDirectionPhrase"]) || !isset($opts["positiveDirectionPhrase"][$p])){
		$opts['positiveDirectionPhrase'][$p]="to the right";
	}
	if (!isset($opts["negativeDirectionPhrase"]) || !isset($opts["negativeDirectionPhrase"][$p])){
		$opts['negativeDirectionPhrase'][$p]="to the left";
	}
	if (!isset($opts["orientationPhrase"]) || !isset($opts["orientationPhrase"][$p])){
		$opts['orientationPhrase'][$p]="horizontal";
	}
	if (!isset($opts["numEo"]) || !isset($opts["numEo"][$p])){
		echo "\$opts['numEo'][".$p."] is missing.";
	}
	if (!isset($opts["numEm"]) || !isset($opts["numEm"][$p])){
		echo "\$opts['numEm'][".$p."] is missing.";
	}
	if (!isset($opts["numEf"]) || !isset($opts["numEf"][$p])){
		echo "\$opts['numEf'][".$p."] is missing.";
	}
	if (!isset($opts["eqTerms"]) || !isset($opts["eqTerms"][$p])){
		echo "\$opts['eqTerms'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["eqTerms"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['eqTerms'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["mathSymo"]) || !isset($opts["mathSymo"][$p])){
		echo "\$opts['mathSymo'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["mathSymo"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['mathSymo'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["mathSymm"]) || !isset($opts["mathSymm"][$p])){
		echo "\$opts['mathSymm'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["mathSymm"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['mathSymm'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["mathSymf"]) || !isset($opts["mathSymf"][$p])){
		echo "\$opts['mathSymf'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["mathSymf"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['mathSymf'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["includeSy"]) || !isset($opts["includeSy"][$p])){
		$opts['includeSy'][$p]="false";
	}
	if (!isset($opts["syList"]) || !isset($opts["syList"][$p])){
		$opts['syList'][$p]='[]';
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["syList"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['syList'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["barSignso"]) || !isset($opts["barSignso"][$p])){
		echo "\$opts['barSignso'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["barSignso"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['barSignso'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["barSignsm"]) || !isset($opts["barSignsm"][$p])){
		echo "\$opts['barSignsm'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["barSignsm"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['barSignsm'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["barSignsf"]) || !isset($opts["barSignsf"][$p])){
		echo "\$opts['barSignsf'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["barSignsf"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['barSignsf'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["barComparisons"]) || !isset($opts["barComparisons"][$p])){
		$opts['barComparisons'][$p]='[]';
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["barComparisons"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['barComparisons'][".$p."] contains a syntax error.";
		};
	}
	$qn=1000*$questionNum+$p;
	$html='<script type="text/javascript" src="https://physci.mesacc.edu/Physics/MOER/BarGraphMomentum/BarGraphMomentumUFa.js">';
	$html.='</script>';
	$html.='<script type="text/javascript">';
	$html.='let questionNum='.$questionNum.';';
	$html.='let questionPartNum='.$p.';';
	$html.='let numEo='.$opts["numEo"][$p].';';
	$html.='let numEm='.$opts["numEm"][$p].';';
	$html.='let numEf='.$opts["numEf"][$p].';';
	$html.="let eqTerms=JSON.parse('".$opts['eqTerms'][$p]."');";
	$html.="let mathSymo=JSON.parse('".$opts['mathSymo'][$p]."');";
	$html.="let mathSymm=JSON.parse('".$opts['mathSymm'][$p]."');";
	$html.="let mathSymf=JSON.parse('".$opts['mathSymf'][$p]."');";
	$html.='let includeSy='.$opts["includeSy"][$p].';';
	$html.="let syList=JSON.parse('".$opts['syList'][$p]."');";
	$html.='let barSignso='.$opts["barSignso"][$p].';';
	$html.='let barSignsm='.$opts["barSignsm"][$p].';';
	$html.='let barSignsf='.$opts["barSignsf"][$p].';';
	$html.="let barComparisons=JSON.parse('".$opts['barComparisons'][$p]."');";
	$html.='let positiveDirectionPhrase="'.$opts["positiveDirectionPhrase"][$p].'";';
	$html.='let negativeDirectionPhrase="'.$opts["negativeDirectionPhrase"][$p].'";';
	$html.='let orientationPhrase="'.$opts["orientationPhrase"][$p].'";';
	$html.='var barGraph'.$qn.'=new BarGraphMomentum(questionNum,questionPartNum,numEo,numEm,numEf,mathSymo,mathSymm,mathSymf,eqTerms,includeSy,syList,barSignso,barSignsm,barSignsf,barComparisons,positiveDirectionPhrase,negativeDirectionPhrase,orientationPhrase);';
	$html.='</script>';
	return $html;
}

function barGraphEnergy($questionNum,$p,$opts){
	if (!isset($opts["numEo"]) || !isset($opts["numEo"][$p])){
		echo "\$opts['numEo'][".$p."] is missing.";
	}
	if (!isset($opts["numEm"]) || !isset($opts["numEm"][$p])){
		echo "\$opts['numEm'][".$p."] is missing.";
	}
	if (!isset($opts["numEf"]) || !isset($opts["numEf"][$p])){
		echo "\$opts['numEf'][".$p."] is missing.";
	}
	if (!isset($opts["eqTerms"]) || !isset($opts["eqTerms"][$p])){
		echo "\$opts['eqTerms'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["eqTerms"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['eqTerms'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["mathSymo"]) || !isset($opts["mathSymo"][$p])){
		echo "\$opts['mathSymo'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["mathSymo"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['mathSymo'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["mathSymm"]) || !isset($opts["mathSymm"][$p])){
		echo "\$opts['mathSymm'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["mathSymm"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['mathSymm'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["mathSymf"]) || !isset($opts["mathSymf"][$p])){
		echo "\$opts['mathSymf'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["mathSymf"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['mathSymf'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["energyTypeso"]) || !isset($opts["energyTypeso"][$p])){
		echo "\$opts['energyTypeso'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["energyTypeso"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['energyTypeso'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["energyTypesm"]) || !isset($opts["energyTypesm"][$p])){
		echo "\$opts['energyTypesm'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["energyTypesm"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['energyTypesm'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["energyTypesf"]) || !isset($opts["energyTypesf"][$p])){
		echo "\$opts['energyTypesf'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["energyTypesf"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['energyTypesf'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["includeSy"]) || !isset($opts["includeSy"][$p])){
		$opts['includeSy'][$p]="false";
	}
	if (!isset($opts["syList"]) || !isset($opts["syList"][$p])){
		$opts['syList'][$p]='[]';
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["syList"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['syList'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["barSignso"]) || !isset($opts["barSignso"][$p])){
		echo "\$opts['barSignso'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["barSignso"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['barSignso'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["barSignsm"]) || !isset($opts["barSignsm"][$p])){
		echo "\$opts['barSignsm'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["barSignsm"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['barSignsm'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["barSignsf"]) || !isset($opts["barSignsf"][$p])){
		echo "\$opts['barSignsf'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["barSignsf"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['barSignsf'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["barComparisons"]) || !isset($opts["barComparisons"][$p])){
		$opts['barComparisons'][$p]='[]';
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["barComparisons"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['barComparisons'][".$p."] contains a syntax error.";
		};
	}
	$qn=1000*$questionNum+$p;
	$html='<script type="text/javascript" src="https://physci.mesacc.edu/Physics/MOER/BarGraphEnergy/BarGraphEnergyUF.js">';
	$html.='</script>';
	$html.='<script type="text/javascript">';
	$html.='let questionNum='.$questionNum.';';
	$html.='let questionPartNum='.$p.';';
	$html.='let numEo='.$opts["numEo"][$p].';';
	$html.='let numEm='.$opts["numEm"][$p].';';
	$html.='let numEf='.$opts["numEf"][$p].';';
	$html.="let eqTerms=JSON.parse('".$opts['eqTerms'][$p]."');";
	$html.="let mathSymo=JSON.parse('".$opts['mathSymo'][$p]."');";
	$html.="let mathSymm=JSON.parse('".$opts['mathSymm'][$p]."');";
	$html.="let mathSymf=JSON.parse('".$opts['mathSymf'][$p]."');";
	$html.="let energyTypeso=JSON.parse('".$opts['energyTypeso'][$p]."');";
	$html.="let energyTypesm=JSON.parse('".$opts['energyTypesm'][$p]."');";
	$html.="let energyTypesf=JSON.parse('".$opts['energyTypesf'][$p]."');";
	$html.='let includeSy='.$opts["includeSy"][$p].';';
	$html.="let syList=JSON.parse('".$opts['syList'][$p]."');";
	$html.='let barSignso='.$opts["barSignso"][$p].';';
	$html.='let barSignsm='.$opts["barSignsm"][$p].';';
	$html.='let barSignsf='.$opts["barSignsf"][$p].';';
	$html.="let barComparisons=JSON.parse('".$opts['barComparisons'][$p]."');";
	$html.='var barGraph'.$qn.'=new BarGraphEnergy(questionNum,questionPartNum,numEo,numEm,numEf,mathSymo,mathSymm,mathSymf,energyTypeso,energyTypesm,energyTypesf,eqTerms,includeSy,syList,barSignso,barSignsm,barSignsf,barComparisons);';
	$html.='</script>';
	return $html;
}

function barGraphAngMomentum($questionNum,$p,$opts){
	if (!isset($opts["axis"]) || !isset($opts["axis"][$p])){
		$opts['axis'][$p]="z";
	}
	if (!isset($opts["feedbackDiagramAngle"]) || !isset($opts["feedbackDiagramAngle"][$p])){
		$opts['feedbackDiagramAngle'][$p]="out";
	}
	if (!isset($opts["numEo"]) || !isset($opts["numEo"][$p])){
		echo "\$opts['numEo'][".$p."] is missing.";
	}
	if (!isset($opts["numEm"]) || !isset($opts["numEm"][$p])){
		echo "\$opts['numEm'][".$p."] is missing.";
	}
	if (!isset($opts["numEf"]) || !isset($opts["numEf"][$p])){
		echo "\$opts['numEf'][".$p."] is missing.";
	}
	if (!isset($opts["eqTerms"]) || !isset($opts["eqTerms"][$p])){
		echo "\$opts['eqTerms'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["eqTerms"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['eqTerms'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["mathSymo"]) || !isset($opts["mathSymo"][$p])){
		echo "\$opts['mathSymo'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["mathSymo"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['mathSymo'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["mathSymm"]) || !isset($opts["mathSymm"][$p])){
		echo "\$opts['mathSymm'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["mathSymm"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['mathSymm'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["mathSymf"]) || !isset($opts["mathSymf"][$p])){
		echo "\$opts['mathSymf'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["mathSymf"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['mathSymf'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["includeSy"]) || !isset($opts["includeSy"][$p])){
		$opts['includeSy'][$p]="false";
	}
	if (!isset($opts["syList"]) || !isset($opts["syList"][$p])){
		$opts['syList'][$p]='[]';
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["syList"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['syList'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["barSignso"]) || !isset($opts["barSignso"][$p])){
		echo "\$opts['barSignso'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["barSignso"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['barSignso'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["barSignsm"]) || !isset($opts["barSignsm"][$p])){
		echo "\$opts['barSignsm'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["barSignsm"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['barSignsm'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["barSignsf"]) || !isset($opts["barSignsf"][$p])){
		echo "\$opts['barSignsf'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["barSignsf"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['barSignsf'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["barComparisons"]) || !isset($opts["barComparisons"][$p])){
		$opts['barComparisons'][$p]='[]';
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["barComparisons"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['barComparisons'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["rotVsStraighto"]) || !isset($opts["rotVsStraighto"][$p])){
		echo "\$opts['rotVsStraighto'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["rotVsStraighto"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['rotVsStraighto'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["rotVsStraightf"]) || !isset($opts["rotVsStraightf"][$p])){
		echo "\$opts['rotVsStraightf'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["rotVsStraightf"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['rotVsStraightf'][".$p."] contains a syntax error.";
		};
	}
	$qn=1000*$questionNum+$p;
	$html='<script type="text/javascript" src="https://physci.mesacc.edu/Physics/MOER/BarGraphAngularMomentum/BarGraphAngularMomentumUF.js">';
	$html.='</script>';
	$html.='<script type="text/javascript">';
	$html.='let questionNum='.$questionNum.';';
	$html.='let questionPartNum='.$p.';';
	$html.='let axis="'.$opts["axis"][$p].'";';
	$html.='let feedbackDiagramAngle="'.$opts["feedbackDiagramAngle"][$p].'";';
	$html.='let numEo='.$opts["numEo"][$p].';';
	$html.='let numEm='.$opts["numEm"][$p].';';
	$html.='let numEf='.$opts["numEf"][$p].';';
	$html.="let eqTerms=JSON.parse('".$opts['eqTerms'][$p]."');";
	$html.="let mathSymo=JSON.parse('".$opts['mathSymo'][$p]."');";
	$html.="let mathSymm=JSON.parse('".$opts['mathSymm'][$p]."');";
	$html.="let mathSymf=JSON.parse('".$opts['mathSymf'][$p]."');";
	$html.='let includeSy='.$opts["includeSy"][$p].';';
	$html.="let syList=JSON.parse('".$opts['syList'][$p]."');";
	$html.='let barSignso='.$opts["barSignso"][$p].';';
	$html.='let barSignsm='.$opts["barSignsm"][$p].';';
	$html.='let barSignsf='.$opts["barSignsf"][$p].';';
	$html.='let rotVsStraighto='.$opts["rotVsStraighto"][$p].';';
	$html.='let rotVsStraightf='.$opts["rotVsStraightf"][$p].';';
	$html.="let barComparisons=JSON.parse('".$opts['barComparisons'][$p]."');";
	//$html.='console.log(questionNum+", "+questionPartNum+", "+numEo+", "+numEm+", "+numEf+"\n "+mathSymo+"\n "+mathSymm+"\n "+mathSymf+"\n "+eqTerms+"\n "+includeSy+"\n "+syList+"\n "+barSignso+"\n "+barSignsm+"\n "+barSignsf+"\n "+rotVsStraighto+"\n "+rotVsStraightf+"\n "+barComparisons+"\n "+axis+"\n "+feedbackDiagramAngle);';
	$html.='var barGraph'.$qn.'=new BarGraphAngMomentum(questionNum,questionPartNum,numEo,numEm,numEf,mathSymo,mathSymm,mathSymf,eqTerms,includeSy,syList,barSignso,barSignsm,barSignsf,rotVsStraighto,rotVsStraightf,barComparisons,axis,feedbackDiagramAngle);';
	$html.='</script>';
	return $html;
}

function fbd($questionNum,$p,$opts) {	
	//Set default values and check for required parts that are missing
	if (!isset($opts["displayLegendTable"]) || !isset($opts["displayLegendTable"][$p])){
		$opts["displayLegendTable"][$p]="false";
	}
	if (!isset($opts["rowsInLegendTable"]) || !isset($opts["rowsInLegendTable"][$p])){
		$opts["rowsInLegendTable"][$p]=1;
	}
	if (!isset($opts["displayTouchingTable"]) || !isset($opts["displayTouchingTable"][$p])){
		$opts["displayTouchingTable"][$p]="false";
	}
	if (!isset($opts["rowsInTouchingTable"]) || !isset($opts["rowsInTouchingTable"][$p])){
		$opts["rowsInTouchingTable"][$p]=1;
	}
	if (!isset($opts["forceAngleIncrement"]) || !isset($opts["forceAngleIncrement"][$p])){
		$opts["forceAngleIncrement"][$p]=45;
	}
	if (!isset($opts["isNormalForceAllowed"]) || !isset($opts["isNormalForceAllowed"][$p])){
		$opts["isNormalForceAllowed"][$p]="true";
	}
	if (!isset($opts["isTensionForceAllowed"]) || !isset($opts["isTensionForceAllowed"][$p])){
		$opts["isTensionForceAllowed"][$p]="true";
	}
	if (!isset($opts["isWeightForceAllowed"]) || !isset($opts["isWeightForceAllowed"][$p])){
		$opts["isWeightForceAllowed"][$p]="true";
	}
	if (!isset($opts["isFrictionForceAllowed"]) || !isset($opts["isFrictionForceAllowed"][$p])){
		$opts["isFrictionForceAllowed"][$p]="true";
	}
	$opts["isDragForceAllowed"][$p]="false";  //Drag forces are not yet implemented.  Hence, this flag is always set to false.
	if (!isset($opts["isContactForceAllowed"]) || !isset($opts["isContactForceAllowed"][$p])){
		$opts["isContactForceAllowed"][$p]="false";
	}
	if (!isset($opts["isElectricForceAllowed"]) || !isset($opts["isElectricForceAllowed"][$p])){
		$opts["isElectricForceAllowed"][$p]="false";
	}
	if (!isset($opts["isMagneticForceAllowed"]) || !isset($opts["isMagneticForceAllowed"][$p])){
		$opts["isMagneticForceAllowed"][$p]="false";
	}
	if (!isset($opts["twoSubscriptLabel"]) || !isset($opts["twoSubscriptLabel"][$p])){
		$opts["twoSubscriptLabel"][$p]="true";
	}
	if (!isset($opts["shapes"]) || !isset($opts["shapes"][$p])){
		echo "\$opts['shapes'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["shapes"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['shapes'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["fbdList"]) || !isset($opts["fbdList"][$p])){
		echo "\$opts['fbdList'][".$p."] is missing.";
	}
	if (!isset($opts["frictionlessSurfaces"]) || !isset($opts["frictionlessSurfaces"][$p])){
		$opts["frictionlessSurfaces"][$p]="";
	}
	if (!isset($opts["relativeMotions"]) || !isset($opts["relativeMotions"][$p])){
		$opts["relativeMotions"][$p]="";
	}
	if (!isset($opts["contactForces"]) || !isset($opts["contactForces"][$p])){
		$opts["contactForces"][$p]="[]";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["contactForces"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['contactForces'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["summary"]) || !isset($opts["summary"][$p])){
		$opts["summary"][$p]="";
	}
	$qn=1000*$questionNum+$p;
	$html='<script type="text/javascript" src="https://physci.mesacc.edu/Physics/MOER/Freebody/FBDUF.js">';
	$html.='</script>';
	$html.='<script type="text/javascript">';
	$html.='let questionNum='.$questionNum.';';
	$html.='let questionPartNum='.$p.';';
	$html.='let displayLegendTable='.$opts["displayLegendTable"][$p].';';
	$html.='let rowsInLegendTable='.$opts["rowsInLegendTable"][$p].';';
	$html.='let displayTouchingTable='.$opts["displayTouchingTable"][$p].';';

	$html.='let rowsInTouchingTable='.$opts["rowsInTouchingTable"][$p].';';
	$html.='let forceAngleIncrement='.$opts["forceAngleIncrement"][$p].';';
	$html.='let isNormalForceAllowed='.$opts["isNormalForceAllowed"][$p].';';
	$html.='let isTensionForceAllowed='.$opts["isTensionForceAllowed"][$p].';';
	$html.='let isWeightForceAllowed='.$opts["isWeightForceAllowed"][$p].';';
	$html.='let isFrictionForceAllowed='.$opts["isFrictionForceAllowed"][$p].';';
	$html.='let isDragForceAllowed='.$opts["isDragForceAllowed"][$p].';';
	$html.='let isContactForceAllowed='.$opts["isContactForceAllowed"][$p].';';
	$html.='let isElectricForceAllowed='.$opts["isElectricForceAllowed"][$p].';';
	$html.='let isMagneticForceAllowed='.$opts["isMagneticForceAllowed"][$p].';';
	$html.='let twoSubscriptLabel='.$opts["twoSubscriptLabel"][$p].';';
	$html.="let shapes=JSON.parse('".$opts['shapes'][$p]."');";
	$html.='let fbdList="'.$opts["fbdList"][$p].'";';
	$html.='let frictionlessSurfaces="'.$opts["frictionlessSurfaces"][$p].'";';
	$html.='let relativeMotions="'.$opts["relativeMotions"][$p].'";';
	$html.="let contactForces=JSON.parse('".$opts['contactForces'][$p]."');";
	$html.='let summary="'.$opts["summary"][$p].'";';
	$html.='var fbd'.$qn.'=new FBD(questionNum,questionPartNum,displayLegendTable,rowsInLegendTable,displayTouchingTable,rowsInTouchingTable,isNormalForceAllowed,isTensionForceAllowed,isWeightForceAllowed,isFrictionForceAllowed,isDragForceAllowed,isContactForceAllowed,isElectricForceAllowed,isMagneticForceAllowed,forceAngleIncrement,twoSubscriptLabel,shapes,fbdList,frictionlessSurfaces,relativeMotions,contactForces,summary);';
	$html.='</script>';
	return $html;
}

function n2($questionNum,$p,$opts) {	
	//Set default values and check for required parts that are missing
	if (!isset($opts["questionN2PartNum"]) || !isset($opts["questionN2PartNum"][$p])){
		echo "\$opts['questionN2PartNum'][".$p."] is missing.";
	}
	if (!isset($opts["displayLegendTable"]) || !isset($opts["displayLegendTable"][$p])){
		$opts["displayLegendTable"][$p]="false";
	}
	if (!isset($opts["rowsInLegendTable"]) || !isset($opts["rowsInLegendTable"][$p])){
		$opts["rowsInLegendTable"][$p]=1;
	}
	if (!isset($opts["displayTouchingTable"]) || !isset($opts["displayTouchingTable"][$p])){
		$opts["displayTouchingTable"][$p]="false";
	}
	if (!isset($opts["rowsInTouchingTable"]) || !isset($opts["rowsInTouchingTable"][$p])){
		$opts["rowsInTouchingTable"][$p]=1;
	}
	if (!isset($opts["forceAngleIncrement"]) || !isset($opts["forceAngleIncrement"][$p])){
		$opts["forceAngleIncrement"][$p]=45;
	}
	if (!isset($opts["coordinateAxesRotate"]) || !isset($opts["coordinateAxesRotate"][$p])){
		$opts["coordinateAxesRotate"][$p]='false';
	}
	if (!isset($opts["initialCoordinateXAxisAngle"]) || !isset($opts["initialCoordinateXAxisAngle"][$p])){
		$opts["initialCoordinateXAxisAngle"][$p]='[0,0,0]';
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["initialCoordinateXAxisAngle"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['initialCoordinateXAxisAngle'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["isNormalForceAllowed"]) || !isset($opts["isNormalForceAllowed"][$p])){
		$opts["isNormalForceAllowed"][$p]="true";
	}
	if (!isset($opts["isTensionForceAllowed"]) || !isset($opts["isTensionForceAllowed"][$p])){
		$opts["isTensionForceAllowed"][$p]="true";
	}
	if (!isset($opts["isWeightForceAllowed"]) || !isset($opts["isWeightForceAllowed"][$p])){
		$opts["isWeightForceAllowed"][$p]="true";
	}
	if (!isset($opts["isFrictionForceAllowed"]) || !isset($opts["isFrictionForceAllowed"][$p])){
		$opts["isFrictionForceAllowed"][$p]="true";
	}
	$opts["isDragForceAllowed"][$p]="false";  //Drag forces are not yet implemented.  Hence, this flag is always set to false.
	if (!isset($opts["isContactForceAllowed"]) || !isset($opts["isContactForceAllowed"][$p])){
		$opts["isContactForceAllowed"][$p]="false";
	}
	if (!isset($opts["isElectricForceAllowed"]) || !isset($opts["isElectricForceAllowed"][$p])){
		$opts["isElectricForceAllowed"][$p]="false";
	}
	if (!isset($opts["isMagneticForceAllowed"]) || !isset($opts["isMagneticForceAllowed"][$p])){
		$opts["isMagneticForceAllowed"][$p]="false";
	}
	if (!isset($opts["twoSubscriptLabel"]) || !isset($opts["twoSubscriptLabel"][$p])){
		$opts["twoSubscriptLabel"][$p]="true";
	}
	if (!isset($opts["shapes"]) || !isset($opts["shapes"][$p])){
		echo "\$opts['shapes'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["shapes"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['shapes'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["fbdList"]) || !isset($opts["fbdList"][$p])){
		echo "\$opts['fbdList'][".$p."] is missing.";
	}
	if (!isset($opts["frictionlessSurfaces"]) || !isset($opts["frictionlessSurfaces"][$p])){
		$opts["frictionlessSurfaces"][$p]="";
	}
	if (!isset($opts["relativeMotions"]) || !isset($opts["relativeMotions"][$p])){
		$opts["relativeMotions"][$p]="";
	}
	if (!isset($opts["contactForces"]) || !isset($opts["contactForces"][$p])){
		$opts["contactForces"][$p]="[]";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["contactForces"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['contactForces'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["stringsWithEndsHavingSameAcceleration"]) || !isset($opts["stringsWithEndsHavingSameAcceleration"][$p])){
		$opts["stringsWithEndsHavingSameAcceleration"][$p]='';
	}
	if (!isset($opts["flagEqualAngleWDifferentLabels"]) || !isset($opts["flagEqualAngleWDifferentLabels"][$p])){
		$opts["flagEqualAngleWDifferentLabels"][$p]="true";
	}
	if (!isset($opts["n2EquationFlags"]) || !isset($opts["n2EquationFlags"][$p])){
		$opts["n2EquationFlags"][$p]="[false,false,false,false,false,false]";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["n2EquationFlags"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['n2EquationFlags'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["summary"]) || !isset($opts["summary"][$p])){
		$opts["summary"][$p]="";
	}
	$qn=1000*$questionNum+$p;
	$html='<script type="text/javascript" src="https://physci.mesacc.edu/Physics/MOER/N2/N2UF.js">';
	$html.='</script>';
	$html.='<script type="text/javascript">';
	$html.='let questionNum='.$questionNum.';';
	$html.='let questionPartNum='.$p.';';	
	$html.='let questionN2PartNum='.$opts["questionN2PartNum"][$p].';';
	$html.='let displayLegendTable='.$opts["displayLegendTable"][$p].';';
	$html.='let rowsInLegendTable='.$opts["rowsInLegendTable"][$p].';';
	$html.='let displayTouchingTable='.$opts["displayTouchingTable"][$p].';';
	$html.='let rowsInTouchingTable='.$opts["rowsInTouchingTable"][$p].';';
	$html.='let forceAngleIncrement='.$opts["forceAngleIncrement"][$p].';';
	$html.='let coordinateAxesRotate='.$opts["coordinateAxesRotate"][$p].';';
	$html.="let initialCoordinateXAxisAngle=JSON.parse('".$opts['initialCoordinateXAxisAngle'][$p]."');";
	$html.='let isNormalForceAllowed='.$opts["isNormalForceAllowed"][$p].';';
	$html.='let isTensionForceAllowed='.$opts["isTensionForceAllowed"][$p].';';
	$html.='let isWeightForceAllowed='.$opts["isWeightForceAllowed"][$p].';';
	$html.='let isFrictionForceAllowed='.$opts["isFrictionForceAllowed"][$p].';';
	$html.='let isDragForceAllowed='.$opts["isDragForceAllowed"][$p].';';
	$html.='let isContactForceAllowed='.$opts["isContactForceAllowed"][$p].';';
	$html.='let isElectricForceAllowed='.$opts["isElectricForceAllowed"][$p].';';
	$html.='let isMagneticForceAllowed='.$opts["isMagneticForceAllowed"][$p].';';
	$html.='let twoSubscriptLabel='.$opts["twoSubscriptLabel"][$p].';';
	$html.="let shapes=JSON.parse('".$opts['shapes'][$p]."');";
	$html.='let fbdList="'.$opts["fbdList"][$p].'";';
	$html.='let frictionlessSurfaces="'.$opts["frictionlessSurfaces"][$p].'";';
	$html.='let relativeMotions="'.$opts["relativeMotions"][$p].'";';
	$html.="let contactForces=JSON.parse('".$opts['contactForces'][$p]."');";
	$html.='let stringsWithEndsHavingSameAcceleration="'.$opts["stringsWithEndsHavingSameAcceleration"][$p].'";';
	$html.='let flagEqualAngleWDifferentLabels='.$opts["flagEqualAngleWDifferentLabels"][$p].';';
	$html.='let summary="'.$opts["summary"][$p].'";';
	$html.="let n2EquationFlags=JSON.parse('".$opts['n2EquationFlags'][$p]."');";
	$html.='var n2'.$qn.'=new N2(questionNum,questionPartNum,questionN2PartNum,displayLegendTable,rowsInLegendTable,displayTouchingTable,rowsInTouchingTable,forceAngleIncrement,coordinateAxesRotate,initialCoordinateXAxisAngle,isNormalForceAllowed,isTensionForceAllowed,isWeightForceAllowed,isFrictionForceAllowed,isDragForceAllowed,isElectricForceAllowed,isMagneticForceAllowed,isContactForceAllowed,twoSubscriptLabel,shapes,fbdList,frictionlessSurfaces,relativeMotions,contactForces,summary,n2EquationFlags,flagEqualAngleWDifferentLabels,stringsWithEndsHavingSameAcceleration);';
	$html.='</script>';
	return $html;
}

function fbdExtended($questionNum,$p,$opts) {
	//Set default values and check for required parts that are missing
	if (!isset($opts["displayLegendTable"]) || !isset($opts["displayLegendTable"][$p])){
		$opts["displayLegendTable"][$p]="false";
	}
	if (!isset($opts["rowsInLegendTable"]) || !isset($opts["rowsInLegendTable"][$p])){
		$opts["rowsInLegendTable"][$p]=1;
	}
	if (!isset($opts["displayTouchingTable"]) || !isset($opts["displayTouchingTable"][$p])){
		$opts["displayTouchingTable"][$p]="false";
	}
	if (!isset($opts["rowsInTouchingTable"]) || !isset($opts["rowsInTouchingTable"][$p])){
		$opts["rowsInTouchingTable"][$p]=1;
	}
	if (!isset($opts["pictureURL"]) || !isset($opts["pictureURL"][$p])){
		echo "\$opts['pictureURL'][".$p."] is missing.";
	}
	if (!isset($opts["forceAngleIncrement"]) || !isset($opts["forceAngleIncrement"][$p])){
		$opts["forceAngleIncrement"][$p]=45;
	}
	if (!isset($opts["isNormalForceAllowed"]) || !isset($opts["isNormalForceAllowed"][$p])){
		$opts["isNormalForceAllowed"][$p]="true";
	}
	if (!isset($opts["isTensionForceAllowed"]) || !isset($opts["isTensionForceAllowed"][$p])){
		$opts["isTensionForceAllowed"][$p]="true";
	}
	if (!isset($opts["isWeightForceAllowed"]) || !isset($opts["isWeightForceAllowed"][$p])){
		$opts["isWeightForceAllowed"][$p]="true";
	}
	if (!isset($opts["isFrictionForceAllowed"]) || !isset($opts["isFrictionForceAllowed"][$p])){
		$opts["isFrictionForceAllowed"][$p]="true";
	}
	$opts["isDragForceAllowed"][$p]="false";  //Drag forces are not yet implemented.  Hence, this flag is always set to false.
	if (!isset($opts["isContactForceAllowed"]) || !isset($opts["isContactForceAllowed"][$p])){
		$opts["isContactForceAllowed"][$p]="false";
	}
	if (!isset($opts["isElectricForceAllowed"]) || !isset($opts["isElectricForceAllowed"][$p])){
		$opts["isElectricForceAllowed"][$p]="false";
	}
	if (!isset($opts["isMagneticForceAllowed"]) || !isset($opts["isMagneticForceAllowed"][$p])){
		$opts["isMagneticForceAllowed"][$p]="false";
	}
	if (!isset($opts["twoSubscriptLabel"]) || !isset($opts["twoSubscriptLabel"][$p])){
		$opts["twoSubscriptLabel"][$p]="true";
	}
	if (!isset($opts["shapes"]) || !isset($opts["shapes"][$p])){
		echo "\$opts['shapes'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["shapes"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['shapes'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["fbdList"]) || !isset($opts["fbdList"][$p])){
		echo "\$opts['fbdList'][".$p."] is missing.";
	}
	if (!isset($opts["system"]) || !isset($opts["system"][$p])){
		echo "\$opts['system'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["system"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['system'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["frictionlessSurfaces"]) || !isset($opts["frictionlessSurfaces"][$p])){
		$opts["frictionlessSurfaces"][$p]="";
	}
	if (!isset($opts["relativeMotions"]) || !isset($opts["relativeMotions"][$p])){
		$opts["relativeMotions"][$p]="";
	}
	if (!isset($opts["frictionForces"]) || !isset($opts["frictionForces"][$p])){
		$opts["frictionForces"][$p]="[]";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["frictionForces"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['frictionForces'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["contactForces"]) || !isset($opts["contactForces"][$p])){
		$opts["contactForces"][$p]="[]";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["contactForces"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['contactForces'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["summary"]) || !isset($opts["summary"][$p])){
		$opts["summary"][$p]="";
	}
	$qn=1000*$questionNum+$p;
	$html='<script type="text/javascript" src="https://physci.mesacc.edu/Physics/MOER/FreebodyExtended/FBDExtendedUF.js">';
	$html.='</script>';
	$html.='<script type="text/javascript">';
	$html.='let questionNum='.$questionNum.';';
	$html.='let questionPartNum='.$p.';';
	$html.='let displayLegendTable='.$opts["displayLegendTable"][$p].';';
	$html.='let rowsInLegendTable='.$opts["rowsInLegendTable"][$p].';';
	$html.='let displayTouchingTable='.$opts["displayTouchingTable"][$p].';';
	$html.='let rowsInTouchingTable='.$opts["rowsInTouchingTable"][$p].';';
	$html.='let pictureURL="'.$opts["pictureURL"][$p].'";';
	$html.='let forceAngleIncrement='.$opts["forceAngleIncrement"][$p].';';
	$html.='let isNormalForceAllowed='.$opts["isNormalForceAllowed"][$p].';';
	$html.='let isTensionForceAllowed='.$opts["isTensionForceAllowed"][$p].';';
	$html.='let isWeightForceAllowed='.$opts["isWeightForceAllowed"][$p].';';
	$html.='let isFrictionForceAllowed='.$opts["isFrictionForceAllowed"][$p].';';
	$html.='let isDragForceAllowed='.$opts["isDragForceAllowed"][$p].';';
	$html.='let isContactForceAllowed='.$opts["isContactForceAllowed"][$p].';';
	$html.='let isElectricForceAllowed='.$opts["isElectricForceAllowed"][$p].';';
	$html.='let isMagneticForceAllowed='.$opts["isMagneticForceAllowed"][$p].';';
	$html.='let twoSubscriptLabel='.$opts["twoSubscriptLabel"][$p].';';
	$html.="let shapes=JSON.parse('".$opts['shapes'][$p]."');";
	$html.='let fbdList="'.$opts["fbdList"][$p].'";';
	$html.="let system=JSON.parse('".$opts['system'][$p]."');";
	$html.='let frictionlessSurfaces="'.$opts["frictionlessSurfaces"][$p].'";';
	$html.='let relativeMotions="'.$opts["relativeMotions"][$p].'";';
	$html.="let frictionForces=JSON.parse('".$opts['frictionForces'][$p]."');";
	$html.="let contactForces=JSON.parse('".$opts['contactForces'][$p]."');";
	$html.='let summary="'.$opts["summary"][$p].'";';
	$html.='var fbdExtended'.$qn.'=new FBDExtended(questionNum,questionPartNum,displayLegendTable,rowsInLegendTable,displayTouchingTable,rowsInTouchingTable,pictureURL,isNormalForceAllowed,isTensionForceAllowed,isWeightForceAllowed,isFrictionForceAllowed,isDragForceAllowed,isContactForceAllowed,isElectricForceAllowed,isMagneticForceAllowed,forceAngleIncrement,twoSubscriptLabel,shapes,fbdList,system,frictionlessSurfaces,relativeMotions,frictionForces,contactForces,summary);';
	$html.='</script>';
	return $html;
}

function n2ExtendedPart1($questionNum,$p,$opts) {
	//Set default values and check for required parts that are missing
	if (!isset($opts["displayLegendTable"]) || !isset($opts["displayLegendTable"][$p])){
		$opts["displayLegendTable"][$p]="false";
	}
	if (!isset($opts["rowsInLegendTable"]) || !isset($opts["rowsInLegendTable"][$p])){
		$opts["rowsInLegendTable"][$p]=1;
	}
	if (!isset($opts["displayTouchingTable"]) || !isset($opts["displayTouchingTable"][$p])){
		$opts["displayTouchingTable"][$p]="false";
	}
	if (!isset($opts["rowsInTouchingTable"]) || !isset($opts["rowsInTouchingTable"][$p])){
		$opts["rowsInTouchingTable"][$p]=1;
	}
	if (!isset($opts["pictureURL"]) || !isset($opts["pictureURL"][$p])){
		echo "\$opts['pictureURL'][".$p."] is missing.";
	}
	if (!isset($opts["accIndicatorScaleFactor"]) || !isset($opts["accIndicatorScaleFactor"][$p])){
		$opts["accIndicatorScaleFactor"][$p]=1;
	}
	if (!isset($opts["accIndicatorPosition"]) || !isset($opts["accIndicatorPosition"][$p])){
		$opts["accIndicatorPosition"][$p]="left";
	}
	if (!isset($opts["displayAngleInControls"]) || !isset($opts["displayAngleInControls"][$p])){
		$opts["displayAngleInControls"][$p]="true";
	}
	if (!isset($opts["displayComponentsInControls"]) || !isset($opts["displayComponentsInControls"][$p])){
		$opts["displayComponentsInControls"][$p]="false";
	}
	if (!isset($opts["forceAngleIncrement"]) || !isset($opts["forceAngleIncrement"][$p])){
		$opts["forceAngleIncrement"][$p]=30;
	}
	if (!isset($opts["coordinateAxesRotate"]) || !isset($opts["coordinateAxesRotate"][$p])){
		$opts["coordinateAxesRotate"][$p]="false";
	}
	if (!isset($opts["initialCoordinateXAxisAngle"]) || !isset($opts["initialCoordinateXAxisAngle"][$p])){
		$opts["initialCoordinateXAxisAngle"][$p]=0;
	}
	if (!isset($opts["isNormalForceAllowed"]) || !isset($opts["isNormalForceAllowed"][$p])){
		$opts["isNormalForceAllowed"][$p]="true";
	}
	if (!isset($opts["isTensionForceAllowed"]) || !isset($opts["isTensionForceAllowed"][$p])){
		$opts["isTensionForceAllowed"][$p]="true";
	}
	if (!isset($opts["isWeightForceAllowed"]) || !isset($opts["isWeightForceAllowed"][$p])){
		$opts["isWeightForceAllowed"][$p]="true";
	}
	if (!isset($opts["isFrictionForceAllowed"]) || !isset($opts["isFrictionForceAllowed"][$p])){
		$opts["isFrictionForceAllowed"][$p]="true";
	}
	$opts["isDragForceAllowed"][$p]="false";  //Drag forces are not yet implemented.  Hence, this flag is always set to false.
	if (!isset($opts["isContactForceAllowed"]) || !isset($opts["isContactForceAllowed"][$p])){
		$opts["isContactForceAllowed"][$p]="false";
	}
	if (!isset($opts["isElectricForceAllowed"]) || !isset($opts["isElectricForceAllowed"][$p])){
		$opts["isElectricForceAllowed"][$p]="false";
	}
	if (!isset($opts["isMagneticForceAllowed"]) || !isset($opts["isMagneticForceAllowed"][$p])){
		$opts["isMagneticForceAllowed"][$p]="false";
	}
	if (!isset($opts["twoSubscriptLabel"]) || !isset($opts["twoSubscriptLabel"][$p])){
		$opts["twoSubscriptLabel"][$p]="true";
	}
	if (!isset($opts["shapes"]) || !isset($opts["shapes"][$p])){
		echo "\$opts['shapes'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["shapes"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['shapes'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["fbdList"]) || !isset($opts["fbdList"][$p])){
		echo "\$opts['fbdList'][".$p."] is missing.";
	}
	if (!isset($opts["system"]) || !isset($opts["system"][$p])){
		echo "\$opts['system'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["system"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['system'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["frictionlessSurfaces"]) || !isset($opts["frictionlessSurfaces"][$p])){
		$opts["frictionlessSurfaces"][$p]="";
	}
	if (!isset($opts["relativeMotions"]) || !isset($opts["relativeMotions"][$p])){
		$opts["relativeMotions"][$p]="";
	}
	if (!isset($opts["frictionForces"]) || !isset($opts["frictionForces"][$p])){
		$opts["frictionForces"][$p]="[]";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["frictionForces"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['frictionForces'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["contactForces"]) || !isset($opts["contactForces"][$p])){
		$opts["contactForces"][$p]="[]";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["contactForces"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['contactForces'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["givenInfo"]) || !isset($opts["givenInfo"][$p])){
		$opts["givenInfo"][$p]="[]";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["givenInfo"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['givenInfo'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["summary"]) || !isset($opts["summary"][$p])){
		$opts["summary"][$p]="";
	}
	if (!isset($opts["flagEqualAngleWDifferentLabels"]) || !isset($opts["flagEqualAngleWDifferentLabels"][$p])){
		$opts["flagEqualAngleWDifferentLabels"][$p]="true";
	}
	if (!isset($opts["questionN2PartNum"]) || !isset($opts["questionN2PartNum"][$p])){
		$opts["questionN2PartNum"][$p]=$p+1;
	}
	if (!isset($opts["n2EquationFlags"]) || !isset($opts["n2EquationFlags"][$p])){
		$opts["n2EquationFlags"][$p]="[true,true]";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["n2EquationFlags"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['n2EquationFlags'][".$p."] contains a syntax error.";
		};
	}
	$qn=1000*$questionNum+$p;
	$html='<script type="text/javascript" src="https://physci.mesacc.edu/Physics/MOER/N2Extended/N2ExtendedPart1UFa.js">';
	$html.='</script>';
	$html.='<script type="text/javascript">';
	$html.='let questionNum='.$questionNum.';';
	$html.='let questionPartNum='.$p.';';
	$html.='let displayLegendTable='.$opts["displayLegendTable"][$p].';';
	$html.='let rowsInLegendTable='.$opts["rowsInLegendTable"][$p].';';
	$html.='let displayTouchingTable='.$opts["displayTouchingTable"][$p].';';
	$html.='let rowsInTouchingTable='.$opts["rowsInTouchingTable"][$p].';';
	$html.='let pictureURL="'.$opts["pictureURL"][$p].'";';
	$html.='let componentTools=JSON.parse("['.$opts["displayComponentsInControls"][$p].','.$opts["displayAngleInControls"][$p].']");';
	$html.='let accIndicatorScaleFactor='.$opts["accIndicatorScaleFactor"][$p].';';
	$html.='let accIndicatorPosition="'.$opts["accIndicatorPosition"][$p].'";';
	$html.='let forceAngleIncrement='.$opts["forceAngleIncrement"][$p].';';
	$html.='let coordinateAxesRotate='.$opts["coordinateAxesRotate"][$p].';';
	$html.='let initialCoordinateXAxisAngle='.$opts["initialCoordinateXAxisAngle"][$p].';';
	$html.='let isNormalForceAllowed='.$opts["isNormalForceAllowed"][$p].';';
	$html.='let isTensionForceAllowed='.$opts["isTensionForceAllowed"][$p].';';
	$html.='let isWeightForceAllowed='.$opts["isWeightForceAllowed"][$p].';';
	$html.='let isFrictionForceAllowed='.$opts["isFrictionForceAllowed"][$p].';';
	$html.='let isDragForceAllowed='.$opts["isDragForceAllowed"][$p].';';
	$html.='let isContactForceAllowed='.$opts["isContactForceAllowed"][$p].';';
	$html.='let isElectricForceAllowed='.$opts["isElectricForceAllowed"][$p].';';
	$html.='let isMagneticForceAllowed='.$opts["isMagneticForceAllowed"][$p].';';
	$html.='let twoSubscriptLabel='.$opts["twoSubscriptLabel"][$p].';';
	$html.="let shapes=JSON.parse('".$opts['shapes'][$p]."');";
	$html.='let fbdList="'.$opts["fbdList"][$p].'";';
	$html.="let system=JSON.parse('".$opts['system'][$p]."');";
	$html.='let frictionlessSurfaces="'.$opts["frictionlessSurfaces"][$p].'";';
	$html.='let relativeMotions="'.$opts["relativeMotions"][$p].'";';
	$html.="let frictionForces=JSON.parse('".$opts['frictionForces'][$p]."');";
	$html.="let contactForces=JSON.parse('".$opts['contactForces'][$p]."');";
	$html.="let givenInfo=JSON.parse('".$opts['givenInfo'][$p]."');";
	$html.='let flagEqualAngleWDifferentLabels='.$opts["flagEqualAngleWDifferentLabels"][$p].';';
	$html.='let summary="'.$opts["summary"][$p].'";';
	$html.='let questionN2PartNum='.$opts["questionN2PartNum"][$p].';';
	$html.="let n2EquationFlags=JSON.parse('".$opts['n2EquationFlags'][$p]."');";
	$html.='var n2ExtendedPart1'.$qn.'=new N2ExtendedPart1(questionNum,questionPartNum,displayLegendTable,rowsInLegendTable,displayTouchingTable,rowsInTouchingTable,pictureURL,componentTools,questionN2PartNum,forceAngleIncrement,coordinateAxesRotate,initialCoordinateXAxisAngle,isNormalForceAllowed,isTensionForceAllowed,isWeightForceAllowed,isFrictionForceAllowed,isDragForceAllowed,isElectricForceAllowed,isMagneticForceAllowed,isContactForceAllowed,twoSubscriptLabel,shapes,fbdList,system,frictionlessSurfaces,relativeMotions,frictionForces,contactForces,summary,n2EquationFlags,flagEqualAngleWDifferentLabels,accIndicatorScaleFactor,accIndicatorPosition,givenInfo);';
	$html.='</script>';
	return $html;
}

function n2ExtendedPart2($questionNum,$p,$opts) {
	//Set default values and check for required parts that are missing
	if (!isset($opts["part1PartNum"]) || !isset($opts["part1PartNum"][$p])){
		echo "\$opts['part1PartNum'][".$p."] is missing.";
	}
	$opts["twoSubscriptLabel"][$p]=$opts["twoSubscriptLabel"][$opts["part1PartNum"][$p]];
	$opts["pictureURL"][$p]=$opts["pictureURL"][$opts["part1PartNum"][$p]];
	$opts["shapes"][$p]=$opts["shapes"][$opts["part1PartNum"][$p]];
	$opts["system"][$p]=$opts["system"][$opts["part1PartNum"][$p]];
	$opts["fbdList"][$p]=$opts["fbdList"][$opts["part1PartNum"][$p]];
	if (!isset($opts["questionN2PartNum"]) || !isset($opts["questionN2PartNum"][$p])){
		$opts["questionN2PartNum"][$p]=$p+1;
	}
	if (!isset($opts["accIndicatorScaleFactor"]) || !isset($opts["accIndicatorScaleFactor"][$p])){
		$opts["accIndicatorScaleFactor"][$p]=1;
	}
	if (!isset($opts["accIndicatorPosition"]) || !isset($opts["accIndicatorPosition"][$p])){
		$opts["accIndicatorPosition"][$p]="left";
	}
	if (!isset($opts["givenInfo"]) || !isset($opts["givenInfo"][$p])){
		$opts["givenInfo"][$p]="[]";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["givenInfo"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['givenInfo'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["n2EquationFlags"]) || !isset($opts["n2EquationFlags"][$p])){
		$opts["n2EquationFlags"][$p]="[true]";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["n2EquationFlags"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['n2EquationFlags'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["pivotNum"]) || !isset($opts["pivotNum"][$p])){
		$opts["pivotNum"][$p]=0;
	}
	$qn=1000*$questionNum+$p;
	$html='<script type="text/javascript" src="https://physci.mesacc.edu/Physics/MOER/N2Extended/N2ExtendedPart2UFa.js">';
	$html.='</script>';
	$html.='<script type="text/javascript">';
	$html.='let part1PartNum='.$opts["part1PartNum"][$p].';';
	$html.='let twoSubscriptLabel='.$opts["twoSubscriptLabel"][$p].';';
	$html.="let shapes=JSON.parse('".$opts['shapes'][$p]."');";
	$html.='let fbdList="'.$opts["fbdList"][$p].'";';
	$html.="let system=JSON.parse('".$opts['system'][$p]."');";
	$html.='let questionNum='.$questionNum.';';
	$html.='let questionPartNum='.$p.';';
	$html.='let questionN2PartNum='.$opts["questionN2PartNum"][$p].';';	$html.='let pictureURL="'.$opts["pictureURL"][$p].'";';
	$html.='let angAccIndicatorScaleFactor='.$opts["accIndicatorScaleFactor"][$p].';';
	$html.='let angAccIndicatorPosition="'.$opts["accIndicatorPosition"][$p].'";';
	$html.="let n2EquationFlags=JSON.parse('".$opts['n2EquationFlags'][$p]."')[0];";
	$html.='let pivotNum="'.$opts["pivotNum"][$p].'";';
	$html.="let givenInfo=JSON.parse('".$opts['givenInfo'][$p]."');";
	$html.='var n2ExtendedPart2'.$qn.'=new N2ExtendedPart2(questionNum,part1PartNum,questionPartNum,questionN2PartNum,pictureURL,twoSubscriptLabel,shapes,fbdList,system,angAccIndicatorScaleFactor,angAccIndicatorPosition,n2EquationFlags,pivotNum,givenInfo);';
	$html.='</script>';
	return $html;
}

function ballOnTrack($questionNum,$p,$opts) {
	if (!isset($opts["trackTypeFlag"]) || !isset($opts["trackTypeFlag"][$p])){
		$opts['trackTypeFlag'][$p]="straight";
	}
	if (!isset($opts["rotationFlag"]) || !isset($opts["rotationFlag"][$p])){
		$opts['rotationFlag'][$p]="false";
	}
	if (!isset($opts["requiredSegments"]) || !isset($opts["requiredSegments"][$p])){
		$opts['requiredSegments'][$p]="[]";
	}
	$qn=1000*$questionNum+$p;
	$html='<script type="text/javascript" src="https://physci.mesacc.edu/Physics/MOER/BallOnTrack/BallOnTrackUF.js">';
	$html.='</script>';
	$html.='<script type="text/javascript">';
	$html.='let questionNum='.$questionNum.';';
	$html.='let questionPartNum='.$p.';';
	$html.='let trackTypeFlag="'.$opts["trackTypeFlag"][$p].'";';
	$html.='let rotationFlag='.$opts["rotationFlag"][$p].';';
	$html.='let requiredSegments='.$opts["requiredSegments"][$p].';';
	$html.='var ballOnTrack'.$qn.'=new BallOnTrack(questionNum,questionPartNum,requiredSegments,rotationFlag,trackTypeFlag);';
	$html.='</script>';
	return $html;
}

function graphsAndTracksI($questionNum,$p,$opts){
	if (!isset($opts["numSegments"]) || !isset($opts["numSegments"][$p])){
		echo "\$opts['numSegments'][".$p."] is missing.";
	}
	if (!isset($opts["maxNumPylons"]) || !isset($opts["maxNumPylons"][$p])){
		$opts['maxNumPylons'][$p]=5;
	}
	if (!isset($opts["numPylons"]) || !isset($opts["numPylons"][$p])){
		echo "\$opts['numPylons'][".$p."] is missing.";
	}
	if (!isset($opts["origin"]) || !isset($opts["origin"][$p])){
		$opts['origin'][$p]=0;
	}
	if (!isset($opts["xo"]) || !isset($opts["xo"][$p])){
		echo "\$opts['xo'][".$p."] is missing.";
	}
	if (!isset($opts["vo"]) || !isset($opts["vo"][$p])){
		echo "\$opts['vo'][".$p."] is missing.";
	}
	if (!isset($opts["numPylonsTarget"]) || !isset($opts["numPylonsTarget"][$p])){
		echo "\$opts['numPylonsTarget'][".$p."] is missing.";
	}
	if (!isset($opts["xoTarget"]) || !isset($opts["xoTarget"][$p])){
		echo "\$opts['xoTarget'][".$p."] is missing.";
	}
	if (!isset($opts["voTarget"]) || !isset($opts["voTarget"][$p])){
		echo "\$opts['voTarget'][".$p."] is missing.";
	}
	$qn=1000*$questionNum+$p;
	$html='<script type="text/javascript" src="https://physci.mesacc.edu/Physics/MOER/GraphsAndTracks/GraphsAndTracksUFa.js">';
	$html.='</script>';
	$html.='<script type="text/javascript">';
	$html.='let questionNum='.$questionNum.';';
	$html.='let questionPartNum='.$p.';';
	$html.='let numSegments='.$opts["numSegments"][$p].';';
	$html.='let maxNumPylons='.$opts["maxNumPylons"][$p].';';
	$html.='let numPylons='.$opts["numPylons"][$p].';';
	$html.='let origin='.$opts["origin"][$p].';';
	$html.='let xo='.$opts["xo"][$p].';';
	$html.='let vo='.$opts["vo"][$p].';';
	$html.='let numPylonsTarget='.$opts["numPylonsTarget"][$p].';';
	$html.='let xoTarget='.$opts["xoTarget"][$p].';';
	$html.='let voTarget='.$opts["voTarget"][$p].';';
	$html.='var gt'.$qn.'=new GraphsAndTracksI(questionNum,questionPartNum,numSegments,maxNumPylons,numPylons,origin,xo,vo,numPylonsTarget,xoTarget,voTarget);';
	$html.='</script>';
	return $html;
}

function graphsAndTracksII($questionNum,$p,$opts){
	if (!isset($opts["numSegments"]) || !isset($opts["numSegments"][$p])){
		echo "\$opts['numSegments'][".$p."] is missing.";
	}
	if (!isset($opts["maxNumPylons"]) || !isset($opts["maxNumPylons"][$p])){
		$opts['maxNumPylons'][$p]=5;
	}
	if (!isset($opts["numPylons"]) || !isset($opts["numPylons"][$p])){
		echo "\$opts['numPylons'][".$p."] is missing.";
	}
	if (!isset($opts["origin"]) || !isset($opts["origin"][$p])){
		$opts['origin'][$p]=0;
	}
	if (!isset($opts["xo"]) || !isset($opts["xo"][$p])){
		echo "\$opts['xo'][".$p."] is missing.";
	}
	if (!isset($opts["vo"]) || !isset($opts["vo"][$p])){
		echo "\$opts['vo'][".$p."] is missing.";
	}
	if (!isset($opts["correctMotion"]) || !isset($opts["correctMotion"][$p])){
		echo "\$opts['correctMotion'][".$p."] is missing.";
	}
	$qn=1000*$questionNum+$p;
	$html='<script type="text/javascript" src="https://physci.mesacc.edu/Physics/MOER/GraphsAndTracksII/GraphsAndTracksIIUFa.js">';
	$html.='</script>';
	$html.='<script type="text/javascript">';
	$html.='let questionNum='.$questionNum.';';
	$html.='let questionPartNum='.$p.';';
	$html.='let numSegments='.$opts["numSegments"][$p].';';
	$html.='let numPylons='.$opts["numPylons"][$p].';';
	$html.='let origin='.$opts["origin"][$p].';';
	$html.='let xo='.$opts["xo"][$p].';';
	$html.='let vo='.$opts["vo"][$p].';';
	$html.='let correctMotion='.$opts["correctMotion"][$p].';';
	$html.='var gt'.$qn.'=new GraphsAndTracksII(questionNum,questionPartNum,numSegments,numPylons,origin,xo,vo,correctMotion);';
	$html.='</script>';
	return $html;
}

function pulleys($questionNum,$p,$opts){
	if (!isset($opts["numStrings"]) || !isset($opts["numStrings"][$p])){
		$opts['numStrings'][$p]=3;
	}
	if (!isset($opts["yellowMassFlag"]) || !isset($opts["yellowMassFlag"][$p])){
		$opts['yellowMassFlag'][$p]="true";
	}
	if (!isset($opts["magentaMassFlag"]) || !isset($opts["magentaMassFlag"][$p])){
		$opts['magentaMassFlag'][$p]="false";
	}
	if (!isset($opts["yellowMass"]) || !isset($opts["yellowMass"][$p])){
		echo "\$opts['yellowMass'][".$p."] is missing.";
	}
	if (!isset($opts["magentaMass"]) || !isset($opts["magentaMass"][$p])){
		echo "\$opts['magentaMass'][".$p."] is missing.";
	}
	if (!isset($opts["scalesFlag"]) || !isset($opts["scalesFlag"][$p])){
		$opts['scalesFlag'][$p]="false";
	}
	$qn=1000*$questionNum+$p;
	$html='<script type="text/javascript" src="https://physci.mesacc.edu/Physics/MOER/Pulleys/PulleysUFa.js">';
	$html.='</script>';
	$html.='<script type="text/javascript">';
	$html.='let questionNum='.$questionNum.';';
	$html.='let questionPartNum='.$p.';';
	$html.='let numStrings='.$opts["numStrings"][$p].';';
	$html.='let yellowMassFlag='.$opts["yellowMassFlag"][$p].';';
	$html.='let magentaMassFlag='.$opts["magentaMassFlag"][$p].';';
	$html.='let yellowMass='.$opts["yellowMass"][$p].';';
	$html.='let magentaMass='.$opts["magentaMass"][$p].';';
	$html.='let scalesFlag='.$opts["scalesFlag"][$p].';';
	$html.='var pulley'.$qn.'=new Pulleys(questionNum,questionPartNum,numStrings,yellowMassFlag,magentaMassFlag,yellowMass,magentaMass,scalesFlag);';
	$html.='</script>';
	return $html;
}

function balance($questionNum,$p){
	$html='<script type="text/javascript" src="https://physci.mesacc.edu/Physics/MOER/MassVolumeDensity/BalanceUF.js">';
	$html.='</script>';
	$html.='<script type="text/javascript">';
	$html.='let questionNum='.$questionNum.';';
	$html.='let questionPartNum='.$p.';';
	$qn=1000*$questionNum+$p;
	$html.='var balance'.$qn.'=new Balance(questionNum,questionPartNum);';
	$html.='</script>';
	return $html;	
}

function volumeDisplacement($questionNum,$p){
	$html='<script type="text/javascript" src="https://physci.mesacc.edu/Physics/MOER/MassVolumeDensity/VolumeDisplacementUF.js">';
	$html.='</script>';
	$html.='<script type="text/javascript">';
	$html.='let questionNum='.$questionNum.';';
	$html.='let questionPartNum='.$p.';';
	$qn=1000*$questionNum+$p;
	$html.='var volumeDisplacment'.$qn.'=new VolumeDisplacement(questionNum,questionPartNum);';
	$html.='</script>';
	return $html;	
}

function currentPotentialDiagrams($questionNum,$p,$opts){
	if (!isset($opts["circuitDiagramURL"]) || !isset($opts["circuitDiagramURL"][$p])){
		echo "\$opts['circuitDiagramURL'][".$p."] is missing.";
	}
	if (!isset($opts["initialAnswer"]) || !isset($opts["initialAnswer"][$p])){
		echo "\$opts['initialAnswer'][".$p."] is missing.";
	}
	if (!isset($opts["correctAnswer"]) || !isset($opts["correctAnswer"][$p])){
		echo "\$opts['correctAnswer'][".$p."] is missing.";
	}
	if (!isset($opts["colorComparisons"]) || !isset($opts["colorComparisons"][$p])){
		echo "\$opts['colorComparisons'][".$p."] is missing.";
	}
	$qn=1000*$questionNum+$p;
	$html='<script type="text/javascript" src="https://physci.mesacc.edu/Physics/MOER/CurrentAndPotentialDiagrams/CurrentAndPotentialDiagramsUFa.js">';
	$html.='</script>';
	$html.='<script type="text/javascript">';
	$html.='let questionNum='.$questionNum.';';
	$html.='let questionPartNum='.$p.';';
	$html.='let circuitDiagramURL="'.$opts["circuitDiagramURL"][$p].'";';
	$html.="let initialAnswer=JSON.parse('".$opts['initialAnswer'][$p]."');";
	$html.="let correctAnswer=JSON.parse('".$opts['correctAnswer'][$p]."');";
	$html.="let colorComparisons=JSON.parse('".$opts['colorComparisons'][$p]."');";
	$html.='var currentPotentialDiagram'.$qn.'=new CurrentPotentialDiagrams(questionNum,questionPartNum,circuitDiagramURL,initialAnswer,correctAnswer,colorComparisons);';
	$html.='</script>';
	return $html;
}

function resistorPuzzleCircuit($questionNum,$p,$opts){
	if (!isset($opts["circuitDiagramURL"]) || !isset($opts["circuitDiagramURL"][$p])){
		echo "\$opts['circuitDiagramURL'][".$p."] is missing.";
	}
	if (!isset($opts["stars"]) || !isset($opts["stars"][$p])){
		$opts['stars'][$p]=2;
	}
	if (!isset($opts["circuitName"]) || !isset($opts["circuitName"][$p])){
		$opts['circuitName'][$p]="Resistor Puzzle Circuit";
	}

	$qn=1000*$questionNum+$p;
	$html='<script type="text/javascript" src="https://physci.mesacc.edu/Physics/MOER/ResistorPuzzleCircuits/ResCircuitsUFa.js">';
	$html.='</script>';
	$html.='<script type="text/javascript">';
	$html.='let questionNum='.$questionNum.';';
	$html.='let questionPartNum='.$p.';';
	$html.='let circuitDiagramURL="'.$opts["circuitDiagramURL"][$p].'";';
	$html.='let stars='.$opts["stars"][$p].';';
	$html.='let circuitName="'.$opts["circuitName"][$p].'";';
	$html.='var circuit'.$qn.'=new ResCircuit(questionNum,questionPartNum,stars,circuitDiagramURL,circuitName);';
	$html.='</script>';
	return $html;
}

function capacitorPuzzleCircuit($questionNum,$p,$opts){
	if (!isset($opts["circuitDiagramURL"]) || !isset($opts["circuitDiagramURL"][$p])){
		echo "\$opts['circuitDiagramURL'][".$p."] is missing.";
	}
	if (!isset($opts["stars"]) || !isset($opts["stars"][$p])){
		$opts['stars'][$p]=2;
	}
	if (!isset($opts["circuitName"]) || !isset($opts["circuitName"][$p])){
		$opts['circuitName'][$p]="Capacitor Puzzle Circuit";
	}

	$qn=1000*$questionNum+$p;
	$html='<script type="text/javascript" src="https://physci.mesacc.edu/Physics/MOER/CapacitorPuzzleCircuits/CapCircuitsUFa.js">';
	$html.='</script>';
	$html.='<script type="text/javascript">';
	$html.='let questionNum='.$questionNum.';';
	$html.='let questionPartNum='.$p.';';
	$html.='let circuitDiagramURL="'.$opts["circuitDiagramURL"][$p].'";';
	$html.='let stars='.$opts["stars"][$p].';';
	$html.='let circuitName="'.$opts["circuitName"][$p].'";';
	$html.='var circuit'.$qn.'=new CapCircuit(questionNum,questionPartNum,stars,circuitDiagramURL,circuitName);';
	$html.='</script>';
	return $html;
}

function electricAndMagneticFields($questionNum,$p,$opts,$answer){
	if (!isset($opts["pictureURL"]) || !isset($opts["pictureURL"][$p])){
		echo "\$opts['pictureURL'][".$p."] is missing.";
	}
	if (!isset($opts["isElectricFieldAllowed"]) || !isset($opts["isElectricFieldAllowed"][$p])){
		$opts['isElectricFieldAllowed'][$p]="true";
	}
	if (!isset($opts["isMagneticFieldAllowed"]) || !isset($opts["isMagneticFieldAllowed"][$p])){
		$opts['isMagneticFieldAllowed'][$p]="false";
	}
	if (!isset($opts["fieldLengthsAreFixed"]) || !isset($opts["fieldLengthsAreFixed"][$p])){
		$opts['fieldLengthsAreFixed'][$p]="true";
	}
	if (!isset($opts["fieldAngleIncrement"]) || !isset($opts["fieldAngleIncrement"][$p])){
		$opts['fieldAngleIncrement'][$p]=1;
	}
	if (!isset($opts["fieldShapes"]) || !isset($opts["fieldShapes"][$p])){
		echo "\$opts['fieldShapes'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["fieldShapes"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['fieldShapes'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["fbdList"]) || !isset($opts["fbdList"][$p])){
		echo "\$opts['fbdList'][".$p."] is missing.";
	}
	if (!isset($opts["summary"]) || !isset($opts["summary"][$p])){
		$opts['summary'][$p]="";
	}
	if (!isset($opts["n2EquationFlags"]) || !isset($opts["n2EquationFlags"][$p])){
		echo "\$opts['n2EquationFlags'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["n2EquationFlags"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['n2EquationFlags'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["questionN2PartNum"]) || !isset($opts["questionN2PartNum"][$p])){
		$opts["questionN2PartNum"][$p]=$p+1;
	}
	if (!isset($opts["questionPartNum2"]) || !isset($opts["questionPartNum2"][$p])){
		$opts['questionPartNum2'][$p]='""';
	}
	if (!isset($answer)){
		echo "\$answer is missing from the arguement list for the electricAndMagneticFields macro.";
	}
	$answer[$p]=[];
	$qn=1000*$questionNum+$p;
	$html='<script type="text/javascript" src="https://physci.mesacc.edu/Physics/MOER/E&BFields/E&BFieldsUFa.js">';
	$html.='</script>';
	$html.='<script type="text/javascript">';
	$html.='let questionNum='.$questionNum.';';
	$html.='let questionPartNum1='.$p.';';
	$html.='let questionPartNum2='.$opts["questionPartNum2"][$p].';';
	$html.='let pictureURL="'.$opts["pictureURL"][$p].'";';
	$html.='let questionN2PartNum='.$opts["questionN2PartNum"][$p].';';
	$html.='let fieldAngleIncrement='.$opts["fieldAngleIncrement"][$p].';';
	$html.='let isElectricFieldAllowed='.$opts["isElectricFieldAllowed"][$p].';';
	$html.='let isMagneticFieldAllowed='.$opts["isMagneticFieldAllowed"][$p].';';
	$html.='let fieldLengthsAreFixed='.$opts["fieldLengthsAreFixed"][$p].';';
	$html.="let shapes=JSON.parse('".$opts['fieldShapes'][$p]."');";
	$html.='let fbdList="'.$opts["fbdList"][$p].'";';
	$html.='let summary="'.$opts["summary"][$p].'";';
	$html.="let n2EquationFlags=JSON.parse('".$opts['n2EquationFlags'][$p]."');";
	$html.="let correctAnswers=".json_encode($answer).";";
	$html.='var ebFields'.$qn.'=new EBFields(questionNum,questionPartNum1,questionPartNum2,pictureURL,questionN2PartNum,fieldAngleIncrement,isElectricFieldAllowed,isMagneticFieldAllowed,fieldLengthsAreFixed,shapes,fbdList,summary,n2EquationFlags,correctAnswers);';
	$html.='</script>';
	return $html;
}

function electricAndMagneticForces($questionNum,$p,$opts,$answer){
	if (!isset($opts["pictureURL"]) || !isset($opts["pictureURL"][$p])){
		echo "\$opts['pictureURL'][".$p."] is missing.";
	}
	if (!isset($opts["isElectricForceAllowed"]) || !isset($opts["isElectricForceAllowed"][$p])){
		$opts['isElectricForceAllowed'][$p]="true";
	}
	if (!isset($opts["isMagneticForceAllowed"]) || !isset($opts["isMagneticForceAllowed"][$p])){
		$opts['isMagneticForceAllowed'][$p]="false";
	}
	if (!isset($opts["forceLengthsAreFixed"]) || !isset($opts["forceLengthsAreFixed"][$p])){
		$opts['forceLengthsAreFixed'][$p]="true";
	}
	if (!isset($opts["forceAngleIncrement"]) || !isset($opts["forceAngleIncrement"][$p])){
		$opts['forceAngleIncrement'][$p]=1;
	}
	if (!isset($opts["forceShapes"]) || !isset($opts["forceShapes"][$p])){
		echo "\$opts['forceShapes'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["forceShapes"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['forceShapes'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["fbdList"]) || !isset($opts["fbdList"][$p])){
		echo "\$opts['fbdList'][".$p."] is missing.";
	}
	if (!isset($opts["summary"]) || !isset($opts["summary"][$p])){
		$opts['summary'][$p]="";
	}
	if (!isset($opts["n2EquationFlags"]) || !isset($opts["n2EquationFlags"][$p])){
		echo "\$opts['n2EquationFlags'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["n2EquationFlags"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['n2EquationFlags'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["questionN2PartNum"]) || !isset($opts["questionN2PartNum"][$p])){
		$opts["questionN2PartNum"][$p]=$p+1;
	}
	if (!isset($opts["questionPartNum1"]) || !isset($opts["questionPartNum1"][$p])){
		$opts['questionPartNum1'][$p]='""';
	}
	if (!isset($answer)){
		echo "\$answer is missing from the arguement list for the electricAndMagneticForces macro.";
	}
	$answer[$p]=[];
	$qn=1000*$questionNum+$p;
	$html='<script type="text/javascript" src="https://physci.mesacc.edu/Physics/MOER/E&MForces/E&MForcesUFa.js">';
	$html.='</script>';
	$html.='<script type="text/javascript">';
	$html.='let questionNum='.$questionNum.';';
	$html.='let questionPartNum1='.$opts["questionPartNum1"][$p].';';
	$html.='let questionPartNum2='.$p.';';
	$html.='let pictureURL="'.$opts["pictureURL"][$p].'";';
	$html.='let questionN2PartNum='.$opts["questionN2PartNum"][$p].';';
	$html.='let forceAngleIncrement='.$opts["forceAngleIncrement"][$p].';';
	$html.='let isElectricForceAllowed='.$opts["isElectricForceAllowed"][$p].';';
	$html.='let isMagneticForceAllowed='.$opts["isMagneticForceAllowed"][$p].';';
	$html.='let forceLengthsAreFixed='.$opts["forceLengthsAreFixed"][$p].';';
	$html.="let shapes=JSON.parse('".$opts['forceShapes'][$p]."');";
	$html.='let fbdList="'.$opts["fbdList"][$p].'";';
	$html.='let summary="'.$opts["summary"][$p].'";';
	$html.="let n2EquationFlags=JSON.parse('".$opts['n2EquationFlags'][$p]."');";
	$html.="let correctAnswers=".json_encode($answer).";";
	$html.='var emForces'.$qn.'=new EMForces(questionNum,questionPartNum1,questionPartNum2,pictureURL,questionN2PartNum,forceAngleIncrement,isElectricForceAllowed,isMagneticForceAllowed,forceLengthsAreFixed,shapes,fbdList,summary,n2EquationFlags,correctAnswers);';
	$html.='</script>';
	return $html;
}

function electricAndMagneticFieldsQualitative($questionNum,$p,$opts){
	if (!isset($opts["pictureURL"]) || !isset($opts["pictureURL"][$p])){
		echo "\$opts['pictureURL'][".$p."] is missing.";
	}
	if (!isset($opts["isElectricFieldAllowed"]) || !isset($opts["isElectricFieldAllowed"][$p])){
		$opts['isElectricFieldAllowed'][$p]="true";
	}
	if (!isset($opts["isMagneticFieldAllowed"]) || !isset($opts["isMagneticFieldAllowed"][$p])){
		$opts['isMagneticFieldAllowed'][$p]="false";
	}
	if (!isset($opts["fieldLengthsAreFixed"]) || !isset($opts["fieldLengthsAreFixed"][$p])){
		$opts['fieldLengthsAreFixed'][$p]="true";
	}
	if (!isset($opts["fieldAngleIncrement"]) || !isset($opts["fieldAngleIncrement"][$p])){
		$opts['fieldAngleIncrement'][$p]=1;
	}
	if (!isset($opts["fieldShapes"]) || !isset($opts["fieldShapes"][$p])){
		echo "\$opts['fieldShapes'][".$p."] is missing.";
	} else {
		try {
			// Attempt to decode the string into an associative array
			$data = json_decode($opts["fieldShapes"][$p], true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			// This block executes ONLY if there is a syntax error
			echo "\$opts['fieldShapes'][".$p."] contains a syntax error.";
		};
	}
	if (!isset($opts["fbdList"]) || !isset($opts["fbdList"][$p])){
		echo "\$opts['fbdList'][".$p."] is missing.";
	}
	if (!isset($opts["summary"]) || !isset($opts["summary"][$p])){
		$opts['summary'][$p]="";
	}
	$answer[$p]=[];
	$qn=1000*$questionNum+$p;
	$html='<script type="text/javascript" src="https://physci.mesacc.edu/Physics/MOER/E&BFieldsQual/E&BFieldsQualUFa.js">';
	$html.='</script>';
	$html.='<script type="text/javascript">';
	$html.='let questionNum='.$questionNum.';';
	$html.='let questionPartNum='.$p.';';
	$html.='let pictureURL="'.$opts["pictureURL"][$p].'";';
	$html.='let fieldAngleIncrement='.$opts["fieldAngleIncrement"][$p].';';
	$html.='let isElectricFieldAllowed='.$opts["isElectricFieldAllowed"][$p].';';
	$html.='let isMagneticFieldAllowed='.$opts["isMagneticFieldAllowed"][$p].';';
	$html.='let fieldLengthsAreFixed='.$opts["fieldLengthsAreFixed"][$p].';';
	$html.="let shapes=JSON.parse('".$opts['fieldShapes'][$p]."');";
	$html.='let fbdList="'.$opts["fbdList"][$p].'";';
	$html.='let summary="'.$opts["summary"][$p].'";';
	$html.='var ebFieldsQual'.$qn.'=new EBFieldsQual(questionNum,questionPartNum,pictureURL,fieldAngleIncrement,isElectricFieldAllowed,isMagneticFieldAllowed,fieldLengthsAreFixed,shapes,fbdList,summary);';
	$html.='</script>';
	return $html;
}

function rightHandRule($questionNum,$p,$opts){
	if (!isset($opts["defaultRule"]) || !isset($opts["defaultRule"][$p])){
		$opts['defaultRule'][$p]=1;
	}
	if (!isset($opts["showRulesButton"]) || !isset($opts["showRulesButton"][$p])){
		$opts['showRulesButton'][$p]="true";
	}
	if (!isset($opts["perpendicularFlag"]) || !isset($opts["perpendicularFlag"][$p])){
		$opts['perpendicularFlag'][$p]="false";
	}
	if (!isset($opts["possibleFlag"]) || !isset($opts["possibleFlag"][$p])){
		$opts['possibleFlag'][$p]="false";
	}
	if (!isset($opts["givenQVBfindF"]) || !isset($opts["givenQVBfindF"][$p])){
		$opts['givenQVBfindF'][$p]="true";
	}
	if (!isset($opts["givenQBFfindV"]) || !isset($opts["givenQBFfindV"][$p])){
		$opts['givenQBFfindV'][$p]="true";
	}
	if (!isset($opts["givenQVFfindB"]) || !isset($opts["givenQVFfindB"][$p])){
		$opts['givenQVFfindB'][$p]="true";
	}
	if (!isset($opts["givenVBFfindQ"]) || !isset($opts["givenVBFfindQ"][$p])){
		$opts['givenVBFfindQ'][$p]="true";
	}
	if (!isset($opts["givenQEfindF"]) || !isset($opts["givenQEfindF"][$p])){
		$opts['givenQEfindF'][$p]="true";
	}
	if (!isset($opts["givenQFfindE"]) || !isset($opts["givenQFfindE"][$p])){
		$opts['givenQFfindE'][$p]="true";
	}
	if (!isset($opts["givenEFfindQ"]) || !isset($opts["givenEFfindQ"][$p])){
		$opts['givenEFfindQ'][$p]="true";
	}
	$qn=1000*$questionNum+$p;
	$html='<script type="text/javascript" src="https://physci.mesacc.edu/Physics/MOER/RightHandRule/RHRUFa.js"">';
	$html.='</script>';
	$html.='<script type="text/javascript">';
	$html.='let questionNum='.$questionNum.';';
	$html.='let questionPartNum='.$p.';';
	$html.='let defaultRule='.$opts["defaultRule"][$p].';';
	$html.='let showRulesButton='.$opts["showRulesButton"][$p].';';
	$html.='let perpendicularFlag='.$opts["perpendicularFlag"][$p].';';
	$html.='let possibleFlag='.$opts["possibleFlag"][$p].';';
	$html.='let givenQVBfindF='.$opts["givenQVBfindF"][$p].';';
	$html.='let givenQBFfindV='.$opts["givenQBFfindV"][$p].';';
	$html.='let givenQVFfindB='.$opts["givenQVFfindB"][$p].';';
	$html.='let givenVBFfindQ='.$opts["givenVBFfindQ"][$p].';';
	$html.='let givenQEfindF='.$opts["givenQEfindF"][$p].';';
	$html.='let givenQFfindE='.$opts["givenQFfindE"][$p].';';
	$html.='let givenEFfindQ='.$opts["givenEFfindQ"][$p].';';
	$html.='var rhr'.$qn.'=new RightHandRule(questionNum,questionPartNum,defaultRule,showRulesButton,perpendicularFlag,possibleFlag,givenQVBfindF,givenQBFfindV,givenQVFfindB,givenVBFfindQ,givenQEfindF,givenQFfindE,givenEFfindQ);';
	$html.='</script>';
	return $html;
}
?>