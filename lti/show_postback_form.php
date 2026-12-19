<?php

/**
 * Generate postback form for getting tzname, and login info if needed.
 * @param  LTI_Message_Launch $launch
 * @param  Imathas_LTI_Database $db
 */
function show_postback_form($launch, $db, $err='') {
  global $imasroot,$staticroot,$installname,$coursetheme,$CFG,$mathimgurl;
  $promptForName = false;
  $promptForAcctCreation = false;
  $promptForLogin = false;
  $needTOS = false;
  $promptForTOS = false;

  $role = standardize_role($launch->get_roles());
  $contextid = $launch->get_platform_context_id();
  $ltiuserid = $launch->get_platform_user_id();
  $platform_id = $launch->get_platform_id();
  $migration_claim = $launch->get_migration_claim();
  // see if we already know who this person is
  $localuserid = $db->get_local_userid($launch, $role);

  if ($role == 'Learner') {
    $localcourse = $db->get_local_course($contextid, $launch);
    if ($localcourse === null) {
      // no course link established yet - abort
      echo _("Course link not established yet.  Notify your instructor they need to click this assignment to set it up.");
      exit;
    }
    if ($localuserid === false) {
      // no local user yet - see if we have enough info
      $name = parse_name_from_launch($launch->get_launch_data());
      if ($name === false) {
        $promptForName = true;
      }
      if (!empty($localcourse->get_allow_direct_login())) {
        $promptForLogin = true;
        $promptForAcctCreation = true;
      }
      // new student accounts require agreeing to terms of use, if configured
      require_once __DIR__.'/../includes/newusercommon.php';
      $needTOS = studentTOSRequired();
      if ($needTOS && !$promptForLogin) {
        // need to show the form so they can agree, even if we have their name
        $promptForTOS = true;
      }
    }
  } else if ($role == 'Instructor') {
    if ($localuserid === false) {
      $name = parse_name_from_launch($launch->get_launch_data());
      $promptForLogin = true;
      // if we allow instructor creation via LTI, see if we know a groupid
      // associated with this deployment; we'll only trust LTI to create instructors
      // if we recognize the deployment and can assign them to a group
      if (!empty($GLOBALS['CFG']['LTI']['allow_instr_create'])) {
        $groups = $db->get_groups($platform_id, $launch->get_deployment_id());
        if (count($groups)>0) {
          $promptForAcctCreation = true;
        }
      }
    }
  }

  $deffirst = '';
  $deflast = '';
  $defemail = '';
  if (!empty($name)) {
    $deffirst = $name[0] ?? '';
    $deflast = $name[1] ?? '';
    if (!empty($launch->get_launch_data()['email'])) {
      $defemail = $launch->get_launch_data()['email'];
    }
  }

  $flexwidth = true;
	$nologo = true;
	$placeinhead = "<script type=\"text/javascript\" src=\"$imasroot/javascript/jstz_min.js?v=121926\" ></script>";
  $placeinhead .= '<script type="text/javascript" src="'.$imasroot.'/javascript/jquery.validate.min.js?v=121926"></script><script type="text/javascript" src="'.$imasroot.'/javascript/jquery.validate.a11y.js?v=121926"></script>';

	require_once "../header.php";
	echo '<h1>'.sprintf(_('Connecting to %s'),$installname).'</h1>';
  if ($err != '') {
    echo '<p class=noticetext>'.$err.'</p>';
  }
  echo '<form id=postbackform method=post class="limitaftervalidate" action="finishlogin.php">';
  echo '<input type=hidden name=launchid value="'.Sanitize::encodeStringForDisplay($launch->get_launch_id()).'"/>';

  if ($promptForLogin) {
    echo '<p>'.sprintf(_('If you already have an account on %s, please enter your username and password below to enable automated signin.'), $installname).'</p>';
    echo '<span class=form><label for="curSID">' .
      Sanitize::encodeStringForDisplay($GLOBALS['loginprompt']). ':</label></span>';
    echo ' <input class=form type=text size=12 id="curSID" name="curSID" autocomplete="username"><BR class=form>';
    echo '<span class=form><label for="curPW">'._('Password').':</label></span>';
    echo ' <input class=form type=password size=20 id="curPW" name="curPW" autocomplete="current-password"><BR class=form>';
    echo '<div class=submit><button type=submit'.($promptForAcctCreation?'':' class="primary"').'>'._('Sign In').'</button></div>';
    if ($promptForAcctCreation) {
      echo '<p>'.sprintf(_('If you do not already have an account on %s, provide the information below to create an account and enable automated signon'),$installname).'</p>';
      echo '<span class=form><label for="SID">'.Sanitize::encodeStringForDisplay($GLOBALS['longloginprompt']).':</label></span> <input class=form type=text size=12 id=SID name=SID autocomplete="username"><BR class=form>';
      require_once __DIR__.'/../includes/newusercommon.php';
      echo '<span class=form><label for="pw1">'._('Choose a password').':</label>'.getPasswordHintHtml().'</span><input class=form type=password size=20 id=pw1 name=pw1 autocomplete="new-password"><BR class=form>';
      echo '<span class=form><label for="pw2">'._('Confirm password').':</label></span> <input class=form type=password size=20 id=pw2 name=pw2 autocomplete="new-password"><BR class=form>';
      echo '<span class=form><label for="firstname">'._('Enter First Name').':</label></span> <input class=form type=text autocomplete="given-name" value="'.Sanitize::encodeStringForDisplay($deffirst).'" size=20 id=firstname name=firstname><BR class=form>';
      echo '<span class=form><label for="lastname">'._('Enter Last Name').':</label></span> <input class=form type=text autocomplete="family-name" value="'.Sanitize::encodeStringForDisplay($deflast).'" size=20 id=lastname name=lastname><BR class=form>';
      echo '<span class=form><label for="email">'._('Enter E-mail address').':</label></span>  <input class=form type=email autocomplete="email" value="'.Sanitize::encodeStringForDisplay($defemail).'" size=60 id=email name=email><BR class=form>';
      echo '<span class=form><label for="msgnot">'._('Notify me by email when I receive a new message').':</label></span><input class=floatleft type=checkbox id=msgnot name=msgnot /><BR class=form>';
      if ($role == 'Instructor' && count($groups) > 1) {
        echo '<span class=form><label for="groupid">'._('Group').':</label></span>';
        echo '<select class=form id=groupid name=groupid>';
        foreach ($groups as $group) {
          echo '<option value="'.Sanitize::onlyInt($group['id']).'">'.Sanitize::encodeStringForDisplay($group['name']).'</option>';
        }
        echo '</select><br class=form>';
      }

      if ($needTOS) {
        echo getStudentTOSAgreeRow();
      }
      echo '<div class=submit><button type=submit>'._('Create Account').'</button></div>';
      $requiredrules = array(
        'curSID'=>'{depends: function(element) {return $("#SID").val()==""}}',
        'curPW'=>'{depends: function(element) {return $("#SID").val()==""}}',
        'SID'=>'{depends: function(element) {return $("#SID").val()!=""}}',
        'pw1'=>'{depends: function(element) {return $("#SID").val()!=""}}',
        'pw2'=>'{depends: function(element) {return $("#SID").val()!=""}}',
        'firstname'=>'{depends: function(element) {return $("#SID").val()!=""}}',
        'lastname'=>'{depends: function(element) {return $("#SID").val()!=""}}',
        'email'=>'{depends: function(element) {return $("#SID").val()!=""}}',
      );
      $extrareq = array('curSID','curPW');
      if ($needTOS) {
        $extrareq[] = 'agree';
        $requiredrules['agree'] = '{depends: function(element) {return $("#SID").val()!=""}}';
      }
      showNewUserValidation('postbackform', $extrareq, $requiredrules);
    } else {
      echo '<script type="text/javascript"> $(function() {
        $("#postbackform").validate({errorElement: "span",
          rules: {
            curSID: {required: true},
            curPW: {required: true}
          },
          submitHandler: function(el,evt) {return submitlimiter(evt);}
        });
      });</script>';
      if ($role === 'Instructor') {
        echo '<p>'.sprintf(_('If you need an account, please visit the %s website to request an account'), $installname).'</p>';
      }
    }
  } else if ($promptForName || $promptForTOS) {
    if ($promptForName) {
      echo '<p>'._('Please provide a little information about yourself').'</p>';
      echo '<span class=form><label for="firstname">'._('Enter First Name').':</label></span> <input class=form type=text autocomplete="given-name" value="'.Sanitize::encodeStringForDisplay($deffirst).'" size=20 id=firstname name=firstname aria-required=true><BR class=form>';
      echo '<span class=form><label for="lastname">'._('Enter Last Name').':</label></span> <input class=form type=text autocomplete="family-name" value="'.Sanitize::encodeStringForDisplay($deflast).'" size=20 id=lastname name=lastname aria-required=true><BR class=form>';
    }
    if ($needTOS) {
      echo getStudentTOSAgreeRow(true);
    }
    echo '<div class=submit><button type=submit class="primary">'._('Continue').'</button></div>';
    echo '<script type="text/javascript"> $(function() {
      $("#postbackform").validate({errorElement: "span",
        rules: {
          '.($promptForName ? 'firstname: {required: true},
          lastname: {required: true}' : '').($promptForName && $needTOS ? ',' : '').($needTOS ? '
          agree: {required: true}' : '').'
        },
        submitHandler: function(el,evt) {return submitlimiter(evt);}
      });
    });</script>';
  }
  ?>
  <input type="hidden" id="tzoffset" name="tzoffset" value="" />
	<input type="hidden" id="tzname" name="tzname" value="">
	<script type="text/javascript">
		 $(function() {
			var thedate = new Date();
			document.getElementById("tzoffset").value = thedate.getTimezoneOffset();
			var tz = jstz.determine();
            document.getElementById("tzname").value = tz.name();
            window.sessionStorage.setItem('LTI1p3_launchid','<?php echo Sanitize::encodeStringForDisplay($launch->get_launch_id());?>');
      <?php
      if (!$promptForLogin && !$promptForName && !$promptForTOS) {
        echo 'document.getElementById("postbackform").submit();';
      }
      ?>
		});
	</script>
  <?php
  echo '</form>';
  if ($needTOS) {
    showStudentTOSText();
  }
  require_once '../footer.php';
}
