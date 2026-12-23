<?php
namespace PaynetEasy\PaynetEasyApi\Transport;

use PaynetEasy\PaynetEasyApi\Exception\RequestException;
use PaynetEasy\PaynetEasyApi\Exception\RequestSentException;
use PaynetEasy\PaynetEasyApi\Exception\ResponseException;
use PaynetEasy\PaynetEasyApi\Exception\ValidationException;
use PaynetEasy\PaynetEasyApi\Transport\Response;
use PaynetEasy\PaynetEasyApi\Util\Validator;

class GatewayClient implements GatewayClientInterface
{
    /**
     * Curl options
     *
     * @var array
     */
    protected $curlOptions = array
    (
        CURLOPT_HEADER         => 0,
        CURLOPT_USERAGENT      => 'PaynetEasy-Client/1.0',
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => 60,
        CURLOPT_POST           => 1,
        CURLOPT_RETURNTRANSFER => 1
    );

    /**
     * {@inheritdoc}
     */
    public function makeRequest(Request $request)
    {
        $this->validateRequest($request);

        $responseString = $this->sendRequest($request);

        return $this->parseReponse($responseString);
    }

    /**
     * Executes request
     *
     * @param       Request         $request        Request to execute
     *
     * @return      string                          PaynetEasy response
     *
     * @throws      RequestException                Error while executing request
     */
    protected function sendRequest(Request $request)
    {
        $curl = curl_init($this->getUrl($request));

        // cURL could not start: nothing was sent
        if ($curl === false)
        {
            $exception = new RequestException('Error occurred: cURL could not be initialized');

            throw $exception->setConnected(false)->setRequestSent(false);
        }

        curl_setopt_array($curl, $this->curlOptions);

        // Allow only HTTPS, so the request can never fall back to a plaintext protocol
        if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS'))
        {
            curl_setopt($curl, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
        }

        curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($request->getRequestFields()));

        $response = curl_exec($curl);

        $curlErrno      = (int) curl_errno($curl);
        $httpCode       = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error_message  = '';
        $error_code     = 0;

        if($curlErrno)
        {
            $error_message  = 'Error occurred: ' . curl_error($curl);
            $error_code     = $curlErrno;
        }
        elseif($httpCode != 200)
        {
            $error_code     = $httpCode;
            $error_message  = "Error occurred. HTTP code: '{$error_code}'";
        }

        // The TLS connection was established (the request could have been read by the gateway),
        // or request data was sent. CURLINFO_PRETRANSFER_TIME is not used: curl 8 reports a
        // time for failed name resolution and refused connections too
        $tlsConnected = curl_getinfo($curl, CURLINFO_APPCONNECT_TIME) > 0;

        // A proxy that refused the tunnel (CONNECT answered with an error code) before TLS:
        // the request size counts only the CONNECT request, nothing reached the gateway
        $proxyRefused = !$tlsConnected
                     && defined('CURLINFO_HTTP_CONNECTCODE')
                     && (int) curl_getinfo($curl, CURLINFO_HTTP_CONNECTCODE) >= 300;

        $connected = $tlsConnected
                  || (curl_getinfo($curl, CURLINFO_REQUEST_SIZE) > 0 && !$proxyRefused);

        if (PHP_VERSION_ID < 80000)
        {
            curl_close($curl); // no effect since PHP 8.0, deprecated in PHP 8.5
        }

        if (!empty($error_message))
        {
            // The request left or may have left: the gateway may have the payment
            if ($connected)
            {
                $exception = new RequestSentException($error_message, $error_code);
            }
            else
            {
                $exception = new RequestException($error_message, $error_code);
                $exception->setConnected(false)->setRequestSent(false);
            }

            throw $exception->setHttpCode($httpCode)->setCurlErrno($curlErrno);
        }
        else
        {
            return $response;
        }
    }

    /**
     * Parse PaynetEasy response from string to Response object
     *
     * @param       string      $response       PaynetEasy response as string
     *
     * @return      Response                    PaynetEasy response as object
     *
     * @throws      ResponseException           Error while parsing
     */
    protected function parseReponse($response)
    {
        if(empty($response))
        {
            throw new ResponseException('PaynetEasy response is empty');
        }

        $responseFields = array();

        parse_str($response, $responseFields);

        // The gateway separates fields with "\n&", so every value ends with a line break
        $responseFields = array_map(function ($value) {
            return is_string($value) ? trim($value) : $value;
        }, $responseFields);

        return new Response($responseFields);
    }

    /**
     * Validates Request
     *
     * @param       Request                 $request        Request for validation
     *
     * @throws      ValidationException                     Request data is invalid
     */
    protected function validateRequest(Request $request)
    {
        $validationErrors = array();

        if (strlen((string) $request->getApiMethod()) == 0)
        {
            $validationErrors[] = 'Request api method is empty';
        }

        if (strlen((string) $request->getEndPoint()) == 0 && strlen((string) $request->getEndPointGroup()) === 0)
        {
            $validationErrors[] = 'Request end point is empty and request end point group is empty. Set one of them.';
        }

        if (strlen((string) $request->getEndPoint()) > 0 && strlen((string) $request->getEndPointGroup()) > 0)
        {
            $validationErrors[] = 'Request end point was set and request end point group was set. Set only one of them.';
        }

        if (count($request->getRequestFields()) === 0)
        {
            $validationErrors[] = 'Request data is empty';
        }

        if (!Validator::validateByRule($request->getGatewayUrl(), Validator::HTTPS_URL, false))
        {
            $validationErrors[] = 'Gateway url does not valid in Request (only https:// urls are allowed)';
        }

        if (!empty($validationErrors))
        {
            throw new ValidationException("Some Request fields are invalid:\n" .
                                          implode(";\n", $validationErrors));
        }
    }

    /**
     * Returns url for payment method, based on request data
     *
     * @param       Request         $request        Request for url creation
     *
     * @return      string      Url
     */
    protected function getUrl(Request $request)
    {
        if (strpos($request->getApiMethod(), 'sync-') === 0)
        {
            $apiMethod = 'sync/' . substr($request->getApiMethod(), strlen('sync-'));
        }
        else
        {
            $apiMethod = $request->getApiMethod();
        }

        if (strlen((string) $request->getEndPointGroup()) > 0)
        {
            $endPoint = "group/{$request->getEndPointGroup()}";
        }
        else
        {
            $endPoint = (string) $request->getEndPoint();
        }

        return "{$request->getGatewayUrl()}/{$apiMethod}/{$endPoint}";
    }
}