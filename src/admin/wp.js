// WordPress globals used across the interface.
const { createElement: h, Fragment, useState, useEffect, useLayoutEffect, useRef, useMemo, useCallback, useContext, createContext, createPortal, createRoot, useId } = window.wp.element;
const { __, _n, _x, sprintf, isRTL } = window.wp.i18n;

const speak = ( text, politeness ) => window.wp.a11y && window.wp.a11y.speak( text, politeness );

export { h, Fragment, useState, useEffect, useLayoutEffect, useRef, useMemo, useCallback, useContext, createContext, createPortal, createRoot, useId, __, _n, _x, sprintf, isRTL, speak };
