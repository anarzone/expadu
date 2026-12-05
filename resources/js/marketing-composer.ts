/**
 * The landing's libraries, built into the site: the security policy allows
 * scripts only from the site itself. The page's own scripts (public
 * /marketing/composer/js) are classic and expect these as globals; they run
 * after this module because module and defer scripts keep document order.
 */
import { gsap } from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';
import Lenis from 'lenis';

gsap.registerPlugin(ScrollTrigger);

Object.assign(window, { gsap, ScrollTrigger, Lenis });
