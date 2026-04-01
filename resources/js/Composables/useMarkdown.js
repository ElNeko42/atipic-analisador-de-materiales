import MarkdownIt from 'markdown-it';
import DOMPurify from 'dompurify';

const md = new MarkdownIt({
    html:        false,
    breaks:      true,
    linkify:     true,
    typographer: false,
});

const defaultLinkOpen = md.renderer.rules.link_open || function (tokens, idx, options, env, self) {
    return self.renderToken(tokens, idx, options);
};
md.renderer.rules.link_open = function (tokens, idx, options, env, self) {
    tokens[idx].attrSet('target', '_blank');
    tokens[idx].attrSet('rel', 'noopener noreferrer');
    return defaultLinkOpen(tokens, idx, options, env, self);
};

export function useMarkdown() {
    const renderMarkdown = (text) => {
        if (!text) return '';
        const raw = md.render(String(text));
        return DOMPurify.sanitize(raw, { ADD_ATTR: ['target', 'rel'] });
    };

    return { renderMarkdown };
}
