<?php
/**
 * @author Semenov Alexander <semenov@skeeks.com>
 * @link http://skeeks.com/
 * @copyright 2010 SkeekS (СкикС)
 * @date 15.04.2016
 */

namespace skeeks\cms\search\controllers;

use skeeks\cms\base\Controller;
use skeeks\cms\helpers\StringHelper;
use skeeks\cms\search\models\CmsContentElement;
use skeeks\cms\search\models\CmsSearchPhrase;
use skeeks\cms\search\services\StorefrontSuggest;
use skeeks\cms\search\services\SuggestQuery;
use skeeks\cms\models\Tree;
use Yii;
use yii\helpers\ArrayHelper;
use yii\helpers\Url;
use yii\web\Response;

/**
 * Class SearchController
 * @package skeeks\cms\controllers
 */
class ResultController extends Controller
{
    /**
     * @return string
     */
    public function actionIndex()
    {
        /*\Yii::$app->seo->canUrlEnableDefaultControllers = ArrayHelper::merge(\Yii::$app->seo->canUrlEnableDefaultControllers, [
            'cmsSearch/result'
        ]);*/


        $searchQuery = \Yii::$app->cmsSearch->searchQuery;
        $this->view->title = StringHelper::ucfirst($searchQuery) . " — результаты поиска";

        return $this->renderContent($this->withPages($this->renderPartial($this->action->id)));
    }

    /**
     * Themes list records of the site only. Pages found by their text stand before that list, unless the theme shows the groups itself:
     * at once or in its second, lazy request.
     */
    private function withPages(string $html): string
    {
        if (strpos($html, 'sx-search-results') !== false || strpos($html, 'sx-search-result-lazy') !== false || \Yii::$app->request->isPjax
            || (int) \Yii::$app->request->get('page', 1) > 1 || !StorefrontSuggest::hasPageTexts()) {
            return $html;
        }
        $query = SuggestQuery::normalize(\Yii::$app->request->get(\Yii::$app->cmsSearch->searchQueryParamName, ''));
        $pages = (new StorefrontSuggest())->page($query, 'pages');

        return ($pages['items'] ? '<div class="container sx-container">'.$this->renderPartial('@skeeks/cms/search/views/result/groups', ['navigationGroups' => ['pages' => $pages], 'only' => ['pages'], 'title' => false]).'</div>' : '').$html;
    }
}
