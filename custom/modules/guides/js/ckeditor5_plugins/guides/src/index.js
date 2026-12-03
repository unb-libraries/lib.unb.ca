/**
 * @file
 * CKEditor 5 plugins provided by the guides module.
 */

import Eresources from './eresources';
import createPlaceholderWidget from './placeholderwidget';
import wcSearchIcon from '../../../../icons/wc-search.svg';
import sciFreeIcon from '../../../../icons/scifree.svg';

const WcSearch = createPlaceholderWidget({
  pluginName: 'WcSearch',
  modelName: 'guidesWcSearch',
  cssClass: 'wc-search',
  imgSrc: '/modules/custom/guides/img/wc-search-placeholder.png',
  toolbarItem: 'wcSearch',
  label: 'UNB WorldCat',
  icon: wcSearchIcon,
});

const SciFree = createPlaceholderWidget({
  pluginName: 'SciFree',
  modelName: 'guidesSciFree',
  cssClass: 'scifree',
  imgSrc: '/modules/custom/guides/img/scifree-placeholder.png',
  toolbarItem: 'sciFree',
  label: 'SciFree',
  icon: sciFreeIcon,
});

export default {
  Eresources,
  WcSearch,
  SciFree,
};
