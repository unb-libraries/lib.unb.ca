/**
 * @file
 * CKEditor 5 plugins provided by the lib_core module.
 */

import createPlaceholderWidget from './placeholderwidget';
import archiveraIcon from '../../../../icons/archivera.svg';

const Archivera = createPlaceholderWidget({
  pluginName: 'Archivera',
  modelName: 'libCoreArchivera',
  cssClass: 'archivera',
  imgSrc: '/modules/custom/lib_core/img/archivera-placeholder.png',
  toolbarItem: 'archivera',
  label: 'Archivera',
  icon: archiveraIcon,
});

export default {
  Archivera,
};
