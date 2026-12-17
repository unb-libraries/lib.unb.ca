/**
 * @file
 * Shared helpers for the lib_core CKEditor 5 plugins.
 */

/**
 * Creates an upcast converter that turns a matching view element (and its
 * whole subtree) into a single atomic model element.
 *
 * Children are deliberately not converted: the model element is a black box
 * whose content is regenerated on downcast.
 *
 * @param {function} matches
 *   Callback receiving a view element; returns TRUE if it should be handled.
 * @param {function} create
 *   Callback receiving (viewElement, modelWriter); returns the model element.
 *
 * @return {function}
 *   A function to pass to `conversion.for('upcast').add()`.
 */
export function atomicUpcast(matches, create) {
  return (dispatcher) => {
    dispatcher.on(
      'element',
      (evt, data, conversionApi) => {
        const { viewItem } = data;
        if (!matches(viewItem)) {
          return;
        }
        if (!conversionApi.consumable.test(viewItem, { name: true })) {
          return;
        }
        const modelElement = create(viewItem, conversionApi.writer);
        if (!conversionApi.safeInsert(modelElement, data.modelCursor)) {
          return;
        }
        conversionApi.consumable.consume(viewItem, {
          name: true,
          attributes: [...viewItem.getAttributeKeys()].filter(
            (key) => key !== 'class',
          ),
          classes: [...viewItem.getClassNames()],
        });
        conversionApi.updateConversionResult(modelElement, data);
      },
      { priority: 'high' },
    );
  };
}
