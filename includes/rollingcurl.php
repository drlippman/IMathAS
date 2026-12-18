<?php
/*
        ---------- RollingCurlX 3.0.2 -----------
        an easy to use curl_multi wrapper for php

            Copyright (c) 2015-2017 Marcus Leath
                    License: MIT
        https://github.com/marcushat/RollingCurlX

        Modified by David Lippman to add:
          setStopAddingTime(time): a time limit after which don't add additional requests
          setPostdataCallback: a function that will transform the request post data
          	This function should take an associative array as input, and output
          	an associate array of (body, header)
*/

class RollingCurlX {
    private $_maxConcurrent = 10; //max. number of simultaneous connections allowed
    private $_options = []; //shared cURL options
    private $_headers = []; //shared cURL request headers
    private $_callback = null; //default callback
    private $_postdatacallback = null; //callback for generating post data
    private $_timeout = 5000; //all individual requests must be completed by this time (in milliseconds)
    private $_stopAddingTime = 0; //stop adding requests to queue after this time (in seconds; 0: don't limit)
    public $requests = []; //request_queue

    public function __construct($max_concurrent = 10) {
        $this->setMaxConcurrent($max_concurrent);
    }

    public function setMaxConcurrent($max_requests) {
        if ($max_requests > 0) {
            $this->_maxConcurrent = $max_requests;
        }
    }

    public function setOptions(array $options) {
        $this->_options = $options;
    }

    public function setHeaders(array $headers) {
        $this->_headers = $headers;
    }

    public function setCallback(callable $callback) {
        $this->_callback = $callback;
    }

    public function setPostdataCallback(callable $callback) {
        $this->_postdatacallback = $callback;
    }

    public function setTimeout($timeout) { //in milliseconds
        if ($timeout > 0) {
            $this->_timeout = $timeout;
        }
    }

    public function setStopAddingTime($timeout) { //in seconds
        if ($timeout >= 0) {
            $this->_stopAddingTime = $timeout;
        }
    }

    //Add a request to the request queue
    public function addRequest(
                        $url,
                        $post_data = null,
                        ?callable $callback = null, //individual callback
                        $user_data = null,
                        ?callable $postdatacallback = null, //callback to generate post_data
                        ?array $options = null, //individual cURL options
                        ?array $headers = null //individual cURL request headers
    ) { //Add to request queue
        $this->requests[] = [
            'url' => $url,
            'post_data' => $post_data,
            'callback' => $callback ?? $this->_callback,
            'post_callback' => $postdatacallback ?? $this->_postdatacallback,
            'user_data' => $user_data,
            'options' => $options,
            'headers' => $headers
        ];
        return count($this->requests) - 1; //return request number/index
    }

    //Reset request queue
    public function reset() {
        $this->requests = [];
    }

    //Execute the request queue
    public function execute() {
        if (empty($this->requests)) {
            return;
        }

        //the request map that maps curl handles to request queue indices
        $requests_map = [];
        $multi_handle = curl_multi_init();
        $startexectime = time();
        $total_requests = count($this->requests);
        $i = 0;

        //fill available concurrency slots (skipping any requests where init_request returns false)
        $queue_next = function () use (&$i, $total_requests, $multi_handle, &$requests_map, $startexectime) {
            $added = 0;
            while (
                count($requests_map) < $this->_maxConcurrent && //under the limit
                $i < $total_requests && //have requests
                ($this->_stopAddingTime == 0 || time() - $startexectime < $this->_stopAddingTime) //within time constraints
            ) {
                if (isset($this->requests[$i]) && $this->init_request($i, $multi_handle, $requests_map)) {
                    $added++;
                }
                $i++;
            }
            return $added;
        };

        $queue_next();
        if (empty($requests_map)) {
            $this->reset();
            curl_multi_close($multi_handle);
            return;
        }

        $active = 0;
        do {
            do {
                $mh_status = curl_multi_exec($multi_handle, $active);
            } while ($mh_status === CURLM_CALL_MULTI_PERFORM);
            if ($mh_status !== CURLM_OK) {
                break;
            }

            //process any completed requests and refill concurrency slots
            $added = 0;
            while ($completed = curl_multi_info_read($multi_handle)) {
                $this->process_request($completed, $multi_handle, $requests_map);
                $added += $queue_next();
            }

            //wait for socket activity if transfers are still active and no brand-new handles need an immediate exec
            if ($active && $added === 0) {
                if (curl_multi_select($multi_handle, 0.1) === -1) {
                    usleep(10000); //10ms fallback if libcurl has no fds ready yet
                }
            }
        } while ($active || !empty($requests_map));

        //clean up any remaining handles if loop aborted early on a CURLM error
        foreach ($requests_map as $req_idx) {
            if (isset($this->requests[$req_idx]['handle'])) {
                $ch = $this->requests[$req_idx]['handle'];
                curl_multi_remove_handle($multi_handle, $ch);
                if (PHP_VERSION_ID < 80000) {
                    curl_close($ch);
                }
            }
        }

        $this->reset();
        curl_multi_close($multi_handle);
    }

    //Build individual cURL options for a request
    private function buildOptions(array $request) {
        $url = $request['url'];
        $post_data = $request['post_data'];
        $individual_opts = $request['options'];
        $individual_headers = $request['headers'];

        if ($post_data !== null && $request['post_callback'] !== null) {
            $proc = call_user_func($request['post_callback'], $post_data);
            if ($proc !== false) {
                if (is_array($proc) && array_key_exists('body', $proc)) {
                    $post_data = $proc['body'];
                } else {
                    $post_data = $proc;
                }
                if (is_array($proc) && !empty($proc['header'])) { //append generated headers to individual headers
                    $individual_headers = !empty($individual_headers)
                        ? array_merge($individual_headers, $proc['header'])
                        : $proc['header'];
                }
            } else {
                return false;
            }
        }

        $options = !empty($individual_opts) ? ($individual_opts + $this->_options) : $this->_options; //merge shared and individual request options
        $headers = !empty($individual_headers)
            ? array_merge($this->_headers, $individual_headers)
            : $this->_headers; //merge shared and individual request headers

        //the below will override the corresponding default or individual options
        $options[CURLOPT_RETURNTRANSFER] = true;

        if (!isset($options[CURLOPT_FOLLOWLOCATION])) {
            $options[CURLOPT_FOLLOWLOCATION] = false;
        }

        //restrict to http/https by default unless caller specified protocol restrictions
        if (!isset($options[CURLOPT_PROTOCOLS]) && (!defined('CURLOPT_PROTOCOLS_STR') || !isset($options[CURLOPT_PROTOCOLS_STR]))) {
            if (defined('CURLOPT_PROTOCOLS_STR')) {
                $options[CURLOPT_PROTOCOLS_STR] = 'http,https';
            } elseif (defined('CURLOPT_PROTOCOLS')) {
                $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
            }
        }

        $options[CURLOPT_CONNECTTIMEOUT_MS] = $this->_timeout;
        $options[CURLOPT_TIMEOUT_MS] = $this->_timeout;
        unset($options[CURLOPT_CONNECTTIMEOUT], $options[CURLOPT_TIMEOUT]);

        if ($url) {
            $options[CURLOPT_URL] = $url;
        }
        if (empty($options[CURLOPT_URL])) {
            return false;
        }

        if (!empty($headers)) {
            $options[CURLOPT_HTTPHEADER] = $headers;
        }

        // set user agent if not already set
        if (!isset($options[CURLOPT_USERAGENT])) {
            $options[CURLOPT_USERAGENT] = class_exists('Sanitize')
                ? Sanitize::simpleASCII($GLOBALS['installname'] ?? 'IMathAS')
                : ($GLOBALS['installname'] ?? 'IMathAS');
        }

        // enable POST method and set POST parameters
        if ($post_data !== null) {
            $options[CURLOPT_POST] = 1;
            $options[CURLOPT_POSTFIELDS] = is_array($post_data) ? http_build_query($post_data) : $post_data;
        }
        return $options;
    }

    private function getHandleKey($ch) {
        if (is_resource($ch)) { // PHP 7
            return (string) $ch;
        }
        return spl_object_id($ch); // PHP 8+
    }

    private function init_request($request_num, $multi_handle, array &$requests_map): bool {
        $request =& $this->requests[$request_num];
        $options = $this->buildOptions($request);
        if ($options === false) {
            // something went wrong; skip this one
            return false;
        }
        $this->addTimer($request);

        $ch = curl_init();
        if ($ch === false) {
            return false;
        }
        $request['options_set'] = $options; //merged options
        $opts_set = curl_setopt_array($ch, $options);
        if (!$opts_set) {
            if (function_exists('debuglog')) {
                debuglog('RollingCurlX: curl_setopt_array failed for ' . ($options[CURLOPT_URL] ?? ''));
            }
            if (PHP_VERSION_ID < 80000) {
                curl_close($ch);
            }
            return false;
        }
        if (curl_multi_add_handle($multi_handle, $ch) !== CURLM_OK) {
            if (PHP_VERSION_ID < 80000) {
                curl_close($ch);
            }
            return false;
        }

        $request['handle'] = $ch;
        $requests_map[$this->getHandleKey($ch)] = $request_num;
        return true;
    }

    private function process_request($completed, $multi_handle, array &$requests_map) {
        $ch = $completed['handle'];
        $ch_hash = $this->getHandleKey($ch);
        $request =& $this->requests[$requests_map[$ch_hash]]; //map handle to request index to get request info

        $request_info = curl_getinfo($ch);
        $request_info['curle'] = $completed['result'];
        $request_info['curle_msg'] = curl_strerror($completed['result']);
        $request_info['handle'] = $ch;
        $request_info['time'] = $time = $this->stopTimer($request); //record request time
        $request_info['url_raw'] = $url = $request['url'];
        $request_info['user_data'] = $user_data = $request['user_data'];
        $request_info['post_data'] = $request['post_data'];

        $curl_errno = ($completed['result'] !== CURLE_OK) ? $completed['result'] : curl_errno($ch);
        $http_code = intval($request_info['http_code']);
        $content = curl_multi_getcontent($ch);
        if ($content === null) {
            $content = '';
        }

        if ($curl_errno !== 0 || $http_code < 200 || $http_code >= 300) {
            //if server responded with cURL error or a non-2xx HTTP status code
            $curl_error = curl_error($ch);
            if ($curl_error === '' && $curl_errno !== 0) {
                $curl_error = curl_strerror($curl_errno);
            }
            if (function_exists('debuglog')) {
                debuglog('request error: ' . $curl_error);
                debuglog('http_code: ' . $http_code);
            }
            $request_info['response_text'] = $content;
            $request_info['error'] = $curl_error;
            $response = false;
        } else { //successful response
            $response = $content;
            $request_info['response_text'] = '';
        }

        //get request info
        $callback = $request['callback'];
        $options = $request['options_set'];

        if ($response !== false && !empty($options[CURLOPT_HEADER])) {
            $k = intval($request_info['header_size']);
            $request_info['response_header'] = substr($response, 0, $k);
            $response = substr($response, $k);
        }

        //remove completed request and its curl handle
        unset($requests_map[$ch_hash], $request['handle']);
        curl_multi_remove_handle($multi_handle, $ch);

        //call the callback function and pass request info and user data to it
        if ($callback) {
            call_user_func($callback, $response, $url, $request_info, $user_data, $time);
        }
        if (PHP_VERSION_ID < 80000) {
            curl_close($ch);
        }
        $request = null; //free up memory now just in case response was large
    }

    private function addTimer(array &$request) { //adds timer to request
        $request['timer'] = microtime(true); //start time
        $request['time'] = false; //default if not overridden by time later
    }

    private function stopTimer(array &$request) {
        $elapsed = microtime(true) - $request['timer'];
        $request['time'] = $elapsed;
        unset($request['timer']);
        return $elapsed;
    }
}
