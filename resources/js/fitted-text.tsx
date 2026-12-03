import { useLayoutEffect, useRef } from 'react';
import type { ReactNode } from 'react';

export function FittedText({ children, className = '', as: Tag = 'span' }: {
    children: ReactNode; className?: string; as?: 'h1' | 'p' | 'span' | 'strong';
}) {
    const container = useRef<HTMLDivElement>(null);
    useLayoutEffect(() => {
        const box = container.current;
        const text = box?.firstElementChild as HTMLElement | null;
        if (!box || !text) return;
        let live = true;
        function fit() {
            if (!live || !box || !text || !box.clientWidth || !box.clientHeight) return;
            let low = 6;
            let high = parseFloat(getComputedStyle(box).fontSize);
            // Measure against the available area so long labels remain fully visible.
            for (let i = 0; i < 12; i++) {
                const size = (low + high) / 2;
                text.style.fontSize = size + 'px';
                if (text.scrollWidth <= box.clientWidth && text.getBoundingClientRect().height <= box.clientHeight) low = size;
                else high = size;
            }
            text.style.fontSize = low + 'px';
        }
        fit();
        const observer = new ResizeObserver(fit);
        observer.observe(box);
        document.fonts.ready.then(fit);
        return () => { live = false; observer.disconnect(); };
    }, [children]);
    return <div className={'fit-text ' + className} ref={container}><Tag>{children}</Tag></div>;
}
