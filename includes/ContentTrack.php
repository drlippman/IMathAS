<?php
/**
 * Helpers for imas_content_track, the log of student activity.
 *
 * When an admin is emulating a user, rows are still recorded under the
 * emulated user, but EMULATED_SEP and the admin's userid are appended to info.
 * Use parseInfo() to separate the two when reading info back.
 */

class ContentTrack
{
    const EMULATED_SEP = '|~emu:';
    const INFO_MAXLEN = 254;

    /**
     * Record an activity in imas_content_track
     * @param int    $userid
     * @param int    $courseid
     * @param string $type
     * @param int    $typeid
     * @param string $info
     * @param int|null $viewtime  defaults to now
     * @return bool
     */
    public static function add($userid, $courseid, $type, $typeid = 0, $info = '', $viewtime = null)
    {
        global $DBH;
        $stm = $DBH->prepare('INSERT INTO imas_content_track (userid,courseid,type,typeid,viewtime,info) VALUES (?,?,?,?,?,?)');
        return $stm->execute([$userid, $courseid, $type, $typeid, $viewtime ?? time(), self::buildInfo($info)]);
    }

    /**
     * Build the info value to store: strips any existing emulation marker from
     * $info, so one can't be faked, then adds one if currently emulating,
     * shortening $info if needed so the marker isn't lost to truncation.
     * @param string $info
     * @return string
     */
    public static function buildInfo($info)
    {
        $info = (string) $info;
        while (strpos($info, self::EMULATED_SEP) !== false) {
            $info = str_replace(self::EMULATED_SEP, '', $info);
        }
        if (!empty($_SESSION['emulateuseroriginaluser'])) {
            $marker = self::EMULATED_SEP . intval($_SESSION['emulateuseroriginaluser']);
            $info = mb_substr($info, 0, self::INFO_MAXLEN - strlen($marker)) . $marker;
        }
        return $info;
    }

    /**
     * Split a stored info value into the original info and the emulating userid.
     * The marker isn't necessarily at the end: rectrack.php appends to info later.
     * @param string|null $info
     * @return array  [info without marker, emulating userid or 0]
     */
    public static function parseInfo($info)
    {
        $info = (string) $info;
        if (preg_match('/' . preg_quote(self::EMULATED_SEP, '/') . '(\d+)/', $info, $m)) {
            return [str_replace($m[0], '', $info), intval($m[1])];
        }
        return [$info, 0];
    }
}
