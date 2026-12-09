<?php

namespace PaynetEasy\PaynetEasyApi\Query;

use PaynetEasy\PaynetEasyApi\Util\StringHelper;
use RuntimeException;

class       QueryFactory
implements  QueryFactoryInterface
{
    /**
     * Interface, that query class must implement
     *
     * @var     string
     */
    static protected $queryInterface = 'PaynetEasy\PaynetEasyApi\Query\QueryInterface';

    /**
     * Query names that have a query class: no other class is loaded for a name
     *
     * @var     array
     */
    static protected $allowedQueries = array
    (
        'account-verification', 'capture', 'create-card-ref', 'get-card-info', 'make-rebill',
        'preauth-form', 'preauth', 'return', 'reversal-status', 'sale-form', 'sale', 'status',
        'sync-account-verification', 'transfer-by-ref', 'transfer-form'
    );

    /**
     * {@inheritdoc}
     */
    public function getQuery($apiQueryName)
    {
        $queryClass = __NAMESPACE__ . '\\' . StringHelper::camelize($apiQueryName) . 'Query';

        if (    in_array(str_replace('_', '-', strtolower((string) $apiQueryName)), static::$allowedQueries, true)
            &&  class_exists($queryClass, true))
        {
            return $this->instantiateQuery($queryClass, $apiQueryName);
        }

        throw new RuntimeException("Unknown query class '{$queryClass}' for query with name '{$apiQueryName}'");
    }

    /**
     * Method check query class and return new query object
     *
     * @param       string      $queryClass         Query class
     * @param       string      $apiQueryName       Query api method name
     *
     * @return      QueryInterface                  New query object
     *
     * @throws      RuntimeException                Query does not implements QueryInterface
     */
    protected function instantiateQuery($queryClass, $apiQueryName)
    {
        if (!is_a($queryClass, static::$queryInterface, true))
        {
            throw new RuntimeException("Query class '{$queryClass}' does not implements '" .
                                       static::$queryInterface . "' interface.");
        }

        return new $queryClass($apiQueryName);
    }
}