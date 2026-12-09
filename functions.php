<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

/**
 * 主题自定义设置
 */
function themeConfig($form)
{
    $logoUrl = new \Typecho\Widget\Helper\Form\Element\Text(
        'logoUrl',
        null,
        null,
        _t('站点 LOGO 地址'),
        _t('在这里填入一个图片 URL 地址, 以在网站标题前加上一个 LOGO')
    );
    $form->addInput($logoUrl->addRule('url', _t('请填写一个合法的URL地址')));
}

/**
 * 辅助函数：输出文章元数据
 */
function postMeta(\Widget\Archive $archive)
{
    ?>
    <ul class="post-meta">
        <li itemprop="author" itemscope itemtype="http://schema.org/Person">
            <?php _e('作者'); ?>: <a itemprop="name" href="<?php $archive->author->permalink(); ?>" rel="author"><?php $archive->author(); ?></a>
        </li>
        <li><?php _e('时间'); ?>:
            <time datetime="<?php $archive->date('c'); ?>" itemprop="datePublished"><?php $archive->date(); ?></time>
        </li>
        <li><?php _e('分类'); ?>: <?php $archive->category(','); ?></li>
        <li itemprop="interactionCount">
            <a itemprop="discussionUrl" href="<?php $archive->permalink() ?>#comments"><?php $archive->commentsNum(_t('暂无评论'), _t('1 条评论'), _t('%d 条评论')); ?></a>
        </li>
    </ul>
    <?php
}

/**
 * 辅助函数：获取分类层次结构树
 * 返回一个包含一级分类及其子分类的数组
 */
function getCategoryTree()
{
    // 获取分类行数据组件 (使用别名避免与全局共享实例冲突导致数据重复)
    $categories = \Widget\Metas\Category\Rows::allocWithAlias('miku_cream_menu');
    $allCats = [];

    // 执行并加载数据 (Typecho 在 alloc 实例化时已自动执行，无需手动调用以防数据重复)

    while ($categories->next()) {
        $allCats[] = [
            'mid'       => $categories->mid,
            'parent'    => $categories->parent,
            'name'      => $categories->name,
            'slug'      => $categories->slug,
            'permalink' => $categories->permalink,
            'count'     => $categories->count
        ];
    }

    $byParent = [];
    foreach ($allCats as $cat) {
        $byParent[$cat['parent']][] = $cat;
    }

    $tree = [];
    if (isset($byParent[0])) {
        foreach ($byParent[0] as $parentCat) {
            $parentCat['children'] = isset($byParent[$parentCat['mid']]) ? $byParent[$parentCat['mid']] : [];
            $tree[] = $parentCat;
        }
    }

    return $tree;
}

/**
 * 自定义分页导航，支持文章归档和评论
 */
function miku_cream_pagination($archive)
{
    ob_start();
    // 使用大 splitPage 强制输出所有页码链接，方便我们提取所有页面的 URL
    $archive->pageNav('&laquo;', '&raquo;', 9999, '...', array('wrapTag' => 'ol', 'itemTag' => 'li'));
    $html = ob_get_clean();

    if (empty($html)) {
        return;
    }

    $page_urls = [];
    $current_page = 1;
    $prev_url = '';
    $next_url = '';

    if (preg_match_all('#<li([^>]*)>(.*?)</li>#is', $html, $li_matches)) {
        foreach ($li_matches[0] as $i => $li_full) {
            $li_attr = $li_matches[1][$i];
            $li_content = $li_matches[2][$i];
            
            // 提取上一页/下一页链接
            if (strpos($li_attr, 'prev') !== false && preg_match('#href="([^"]+)"#', $li_content, $m)) {
                $prev_url = $m[1];
            } elseif (strpos($li_attr, 'next') !== false && preg_match('#href="([^"]+)"#', $li_content, $m)) {
                $next_url = $m[1];
            } else {
                // 提取页码链接
                if (strpos($li_attr, 'current') !== false) {
                    if (preg_match('#([0-9]+)#', strip_tags($li_content), $m)) {
                        $page_num = intval($m[1]);
                        $current_page = $page_num;
                    }
                    if (preg_match('#href="([^"]+)"#', $li_content, $m)) {
                        $page_urls[$current_page] = $m[1];
                    }
                } else {
                    if (preg_match('#href="([^"]+)"[^>]*>([0-9]+)</a>#', $li_content, $m)) {
                        $page_urls[intval($m[2])] = $m[1];
                    }
                }
            }
        }
    }

    $total_pages = count($page_urls) > 0 ? max(max(array_keys($page_urls)), $current_page) : $current_page;

    if ($total_pages <= 1) {
        return;
    }

    $C = $current_page;
    $T = $total_pages;

    // 计算需要显示的页码
    $candidates = [];
    $candidates[] = 1; // 首页
    if ($C - 1 >= 1) {
        $candidates[] = $C - 1; // 前一页
    }
    $candidates[] = $C; // 当前页
    if ($C + 1 <= $T) {
        $candidates[] = $C + 1; // 后一位
    }
    if ($C + 2 <= $T) {
        $candidates[] = $C + 2; // 后两位
    }
    $candidates[] = $T; // 尾页

    $pages = array_unique($candidates);
    sort($pages);

    echo '<ol class="page-navigator">';

    // 上一页按钮
    if ($C > 1) {
        $prev_link = isset($page_urls[$C - 1]) ? $page_urls[$C - 1] : $prev_url;
        echo '<li class="prev"><a href="' . htmlspecialchars($prev_link) . '">&laquo; ' . _t('上一页') . '</a></li>';
    }

    // 循环输出页码
    for ($i = 0; $i < count($pages); $i++) {
        $p = $pages[$i];
        
        // 检查是否需要插入省略号
        if ($i > 0 && $p - $pages[$i - 1] > 1) {
            echo '<li><span>...</span></li>';
        }
        
        if ($p == $C) {
            echo '<li class="current"><span>' . $p . '</span></li>';
        } else {
            $link = isset($page_urls[$p]) ? $page_urls[$p] : '';
            echo '<li><a href="' . htmlspecialchars($link) . '">' . $p . '</a></li>';
        }
    }

    // 下一页按钮
    if ($C < $T) {
        $next_link = isset($page_urls[$C + 1]) ? $page_urls[$C + 1] : $next_url;
        echo '<li class="next"><a href="' . htmlspecialchars($next_link) . '">' . _t('下一页') . ' &raquo;</a></li>';
    }

    echo '</ol>';
}

/**
 * 安全文章摘要：在截断前先剥离 <script>/<style>/<noscript> 整块内容，
 * 避免文章内嵌交互小组件的源码泄漏到首页/归档卡片摘要中。
 */
function miku_cream_excerpt(\Widget\Archive $archive, $length = 150, $trim = '...')
{
    ob_start();
    $archive->content();
    $html = ob_get_clean();

    $clean = preg_replace('#<(script|style|noscript)\b[^>]*>[\s\S]*?</\1\s*>#i', ' ', (string) $html);
    $text = html_entity_decode(strip_tags((string) $clean), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = trim((string) preg_replace('/\s+/u', ' ', $text));

    if ($text === '') {
        return;
    }

    if (function_exists('mb_strlen') && function_exists('mb_substr')) {
        if (mb_strlen($text, 'UTF-8') > $length) {
            $text = mb_substr($text, 0, $length, 'UTF-8') . $trim;
        }
    } elseif (strlen($text) > $length) {
        $text = substr($text, 0, $length) . $trim;
    }

    echo htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

/**
 * 渲染单篇文章正文：
 * 1. 在 Typecho 内置 HyperDown 解析前，保护嵌套原生 HTML 块、<details> 折叠块
 *    以及 LaTeX \(...\) / \[...\] 公式界定符，避免 HyperDown 将 4 空格缩进的嵌套
 *    HTML 误判为代码块、提前闭合 <details> 或吞掉公式反斜杠；
 * 2. 再交由 miku_cream_render_widgets() 将富样式/交互小组件封装进受限沙盒 iframe。
 */
function miku_cream_render_post_content(\Widget\Archive $archive)
{
    if (!empty($archive->hidden)) {
        $archive->content();
        return;
    }

    $rawText = '';
    try {
        $rawText = (string) $archive->text;
    } catch (\Throwable $e) {
        $rawText = '';
    }
    $isMarkdown = !empty($archive->isMarkdown) || strpos($rawText, '<!--markdown-->') === 0;

    // 注意：不能用 is_callable([$archive, 'markdown'])，因为 Typecho\Widget 定义了魔术方法 __call()，
    // is_callable 会误判为 true 并静默返回 null 导致正文空白。必须直接检测实际的 Markdown 静态/实例解析类。
    $convertMarkdown = null;
    if ($isMarkdown && trim($rawText) !== '') {
        if (class_exists('\Utils\Markdown') && method_exists('\Utils\Markdown', 'convert')) {
            $convertMarkdown = static function ($md) {
                return (string) \Utils\Markdown::convert($md);
            };
        } elseif (class_exists('\Utils\HyperDown') && method_exists('\Utils\HyperDown', 'makeHtml')) {
            $convertMarkdown = static function ($md) {
                $parser = new \Utils\HyperDown();
                return (string) $parser->makeHtml($md);
            };
        } elseif (class_exists('\Markdown') && method_exists('\Markdown', 'convert')) {
            $convertMarkdown = static function ($md) {
                return (string) \Markdown::convert($md);
            };
        }
    }

    if ($convertMarkdown !== null) {
        try {
            $markdown = (string) preg_replace('/^<!--markdown-->/', '', $rawText);
            $markdown = str_replace(["\r\n", "\r"], "\n", $markdown);
            $markdown = (string) preg_replace('/^[ \t]*<!--\s*more\s*-->[ \t]*$/im', '', $markdown);
            $html = miku_cream_convert_markdown_safe($markdown, $convertMarkdown, 0);
            if (trim($html) !== '' || trim($markdown) === '') {
                echo miku_cream_render_widgets($html);
                return;
            }
        } catch (\Throwable $e) {
            // 任何异常均安全回退到 Typecho 原生输出。
        }
    }

    ob_start();
    $archive->content();
    echo miku_cream_render_widgets(ob_get_clean());
}

/**
 * 判断字符串指定位置前是否有奇数个反斜杠（即是否被转义）。
 */
function miku_cream_is_escaped($text, $pos)
{
    $count = 0;
    $i = $pos - 1;
    while ($i >= 0 && $text[$i] === '\\') {
        $count++;
        $i--;
    }
    return ($count % 2) === 1;
}

/**
 * 在调用 HyperDown 转换 Markdown 前，依次保护围栏代码块、平衡原生 HTML 块、
 * <details> 折叠块、行内代码以及 LaTeX \(...\) / \[...\] 定界符。
 */
/**
 * MDmeow-compatible inline ==highlight==. Run after protecting code/math/HTML
 * blocks and before HyperDown so nested Markdown still receives normal parsing.
 */
function miku_cream_apply_highlights($text)
{
    if (strpos($text, '==') === false) return $text;
    $pattern = <<<'REGEX'
~^[ \t]{4}[^\n]*(*SKIP)(*F)|\\[^\n](*SKIP)(*F)|<!--[\s\S]*?-->(*SKIP)(*F)|<[^<>\n]+>(*SKIP)(*F)|\]\((?:\\.|[^)\n])*\)(*SKIP)(*F)|(?<![A-Za-z0-9=])==(?=[^\s=])((?:\\.|[^\\\n])*?)(?<![\s=\\])==(?![A-Za-z0-9=])
~mux
REGEX;
    $result = preg_replace_callback($pattern, static function ($m) {
        $inner = $m[1];
        // HyperDown can swallow </mark> into an autolink. Convert both bare
        // addresses and MDmeow's angle-bracket autolinks to explicit links.
        $asLink = static function ($url) {
            return '[' . $url[1] . '](' . $url[1] . ')';
        };
        $inner = preg_replace_callback('~<(https?://[^\s<>\[\]()]+)>~u', $asLink, $inner);
        $inner = preg_replace_callback('~(?<![<(\"\[])\b(https?://[^\s<>\[\]()]+)$~u', $asLink, $inner);
        return '<mark>' . $inner . '</mark>';
    }, $text);
    return $result === null ? $text : $result;
}

function miku_cream_convert_markdown_safe($markdown, callable $convertMarkdown, $depth = 0)
{
    $markdown = (string) $markdown;
    if ($markdown === '' || $depth > 4) {
        return (string) $convertMarkdown($markdown);
    }

    $tok = 'MIKUPROTECT' . (function_exists('random_bytes')
        ? bin2hex(random_bytes(4))
        : substr(md5(uniqid('', true)), 0, 8));

    $fences = [];
    $rawHtmlBlocks = [];
    $inlineCodes = [];
    $inlineRestores = [];

    // 1. 暂存围栏代码块（``` / ~~~），防止后续扫描误伤代码示例。
    $lines = explode("\n", $markdown);
    $afterFences = [];
    $inFence = false;
    $fenceChar = '';
    $fenceLen = 0;
    $fenceBuf = [];

    foreach ($lines as $line) {
        if (!$inFence) {
            if (preg_match('/^[ ]{0,3}(`{3,}|~{3,})(.*)$/', $line, $m)) {
                $char = $m[1][0];
                $info = $m[2];
                if ($char !== '`' || strpos($info, '`') === false) {
                    $inFence = true;
                    $fenceChar = $char;
                    $fenceLen = strlen($m[1]);
                    $fenceBuf = [$line];
                    continue;
                }
            }
            $afterFences[] = $line;
        } else {
            $fenceBuf[] = $line;
            if (preg_match('/^[ ]{0,3}' . preg_quote($fenceChar, '/') . '{' . $fenceLen . ',}[ \t]*$/', $line)) {
                $idx = count($fences);
                $fences[$idx] = implode("\n", $fenceBuf);
                $afterFences[] = $tok . 'FENCE' . $idx . 'END';
                $inFence = false;
                $fenceBuf = [];
            }
        }
    }
    if ($inFence && !empty($fenceBuf)) {
        $idx = count($fences);
        $fences[$idx] = implode("\n", $fenceBuf);
        $afterFences[] = $tok . 'FENCE' . $idx . 'END';
    }

    // 2. 保护平衡的原生 HTML 块（含深度缩进嵌套）以及 <details> 折叠块。
    $afterHtml = [];
    $lineCount = count($afterFences);
    $i = 0;

    while ($i < $lineCount) {
        $line = $afterFences[$i];

        // 2a. <details>...</details>：保留外层标签和 <summary>，递归渲染内部 Markdown。
        if (preg_match('/^[ ]{0,3}<details(?=[\s>])/i', $line)) {
            $openDepth = 0;
            $hasSeenOpen = false;
            $endIdx = -1;
            for ($j = $i; $j < $lineCount; $j++) {
                $cur = $afterFences[$j];
                if (preg_match_all('/<details(?=[\s>])[^>]*>/i', $cur, $opens)) {
                    foreach ($opens[0] as $openTag) {
                        if (!preg_match('/\/\s*>$/', $openTag)) {
                            $openDepth++;
                            $hasSeenOpen = true;
                        }
                    }
                }
                $openDepth -= preg_match_all('/<\/details\s*>/i', $cur);
                if ($hasSeenOpen && $openDepth <= 0) {
                    $endIdx = $j;
                    break;
                }
            }
            if ($endIdx >= $i) {
                $fullDetails = implode("\n", array_slice($afterFences, $i, $endIdx - $i + 1));
                if (preg_match('/^[ ]{0,3}(<details\b[^>]*>)([\s\S]*)(<\/details\s*>)[ \t]*$/i', $fullDetails, $dm)) {
                    $openTag = $dm[1];
                    $inner = $dm[2];
                    $closeTag = $dm[3];
                    $summaryTag = '';
                    if (preg_match('/^\s*(<summary\b[^>]*>[\s\S]*?<\/summary\s*>)/i', $inner, $sm)) {
                        $summaryTag = $sm[1];
                        $inner = substr($inner, strlen($sm[0]));
                    }
                    $innerTrimmed = trim($inner);
                    $renderedInner = '';
                    if ($innerTrimmed !== '') {
                        if (!empty($fences)) {
                            $innerTrimmed = (string) preg_replace_callback(
                                '#' . preg_quote($tok, '#') . 'FENCE(\d+)END#',
                                static function ($fm) use ($fences) {
                                    $fi = (int) $fm[1];
                                    return isset($fences[$fi]) ? $fences[$fi] : $fm[0];
                                },
                                $innerTrimmed
                            );
                        }
                        $renderedInner = miku_cream_convert_markdown_safe($innerTrimmed, $convertMarkdown, $depth + 1);
                    }
                    $idx = count($rawHtmlBlocks);
                    $rawHtmlBlocks[$idx] = $openTag . "\n" . $summaryTag . "\n" . $renderedInner . "\n" . $closeTag;
                    $afterHtml[] = '';
                    $afterHtml[] = $tok . 'HTML' . $idx . 'END';
                    $afterHtml[] = '';
                    $i = $endIdx + 1;
                    continue;
                }
            }
        }

        // 2b. <style> / <script> 原始块（避免 HyperDown 插入 <br> 或转义字符）。
        if (preg_match('/^[ ]{0,3}<(style|script)(?=[\s>])/i', $line, $sm)) {
            $tag = strtolower($sm[1]);
            $endIdx = -1;
            for ($j = $i; $j < $lineCount; $j++) {
                if (preg_match('/<\/' . $tag . '\s*>/i', $afterFences[$j])) {
                    $endIdx = $j;
                    break;
                }
            }
            if ($endIdx >= $i && !preg_match('/<\/' . $tag . '\s*>\s*\S/i', $afterFences[$endIdx])) {
                $idx = count($rawHtmlBlocks);
                $rawHtmlBlocks[$idx] = implode("\n", array_slice($afterFences, $i, $endIdx - $i + 1));
                $afterHtml[] = '';
                $afterHtml[] = $tok . 'HTML' . $idx . 'END';
                $afterHtml[] = '';
                $i = $endIdx + 1;
                continue;
            }
        }

        // 2c. 平衡的容器 HTML 块（div/table/section/article/figure/form/svg/canvas）。
        if (preg_match('/^[ ]{0,3}<(div|table|section|article|figure|form|svg|canvas)(?=[\s>\/])/i', $line, $hm)) {
            $tag = strtolower($hm[1]);
            $openDepth = 0;
            $hasSeenOpen = false;
            $endIdx = -1;
            for ($j = $i; $j < $lineCount; $j++) {
                $cur = $afterFences[$j];
                if (preg_match_all('/<' . $tag . '(?=[\s>\/])[^>]*>/i', $cur, $opens)) {
                    foreach ($opens[0] as $openTag) {
                        if (!preg_match('/\/\s*>$/', $openTag)) {
                            $openDepth++;
                            $hasSeenOpen = true;
                        }
                    }
                }
                $openDepth -= preg_match_all('/<\/' . $tag . '\s*>/i', $cur);
                if ($hasSeenOpen && $openDepth <= 0) {
                    $endIdx = $j;
                    break;
                }
            }
            if ($endIdx >= $i) {
                $blockText = implode("\n", array_slice($afterFences, $i, $endIdx - $i + 1));
                // 保留仅用于对齐包裹 Markdown 内容的简单 `<div align="...">\n\nMarkdown\n\n</div>`。
                $isSimpleAlignWrapper = $tag === 'div'
                    && strpos($blockText, "\n\n") !== false
                    && preg_match('/^[ ]{0,3}<div\s+align=["\']?(?:left|center|right)["\']?\s*>/i', $line)
                    && !preg_match('/<\s*(?:script|style|input|button|select|textarea|output|canvas|meter|progress|form|table|svg|div)\b/i', substr($blockText, strlen($line)));
                if (!$isSimpleAlignWrapper) {
                    $idx = count($rawHtmlBlocks);
                    $rawHtmlBlocks[$idx] = $blockText;
                    $afterHtml[] = '';
                    $afterHtml[] = $tok . 'HTML' . $idx . 'END';
                    $afterHtml[] = '';
                    $i = $endIdx + 1;
                    continue;
                }
            }
        }

        $afterHtml[] = $line;
        $i++;
    }

    $body = implode("\n", $afterHtml);

    // 3. 暂存行内代码（`...`），保护代码示例里的 \(...\) / \[...\]。
    $len = strlen($body);
    $maskedInline = '';
    $pos = 0;
    while ($pos < $len) {
        $tickPos = strpos($body, '`', $pos);
        if ($tickPos === false) {
            $maskedInline .= substr($body, $pos);
            break;
        }
        $maskedInline .= substr($body, $pos, $tickPos - $pos);
        $tickCount = 0;
        while ($tickPos + $tickCount < $len && $body[$tickPos + $tickCount] === '`') {
            $tickCount++;
        }
        $delimiter = str_repeat('`', $tickCount);
        $searchFrom = $tickPos + $tickCount;
        $closePos = false;
        while ($searchFrom < $len) {
            $cand = strpos($body, $delimiter, $searchFrom);
            if ($cand === false) {
                break;
            }
            $beforeOk = ($cand === 0 || $body[$cand - 1] !== '`');
            $afterIdx = $cand + $tickCount;
            $afterOk = ($afterIdx >= $len || $body[$afterIdx] !== '`');
            if ($beforeOk && $afterOk) {
                $closePos = $cand;
                break;
            }
            $searchFrom = $cand + 1;
        }
        if ($closePos !== false) {
            $codeSpan = substr($body, $tickPos, ($closePos + $tickCount) - $tickPos);
            $idx = count($inlineCodes);
            $inlineCodes[$idx] = $codeSpan;
            $maskedInline .= $tok . 'CODE' . $idx . 'END';
            $pos = $closePos + $tickCount;
        } else {
            $maskedInline .= $delimiter;
            $pos = $tickPos + $tickCount;
        }
    }

    // 4. 保护 LaTeX 块级公式 \[...\]（防止 HyperDown 吞掉反斜杠）。
    $out = '';
    $pos = 0;
    $textLen = strlen($maskedInline);
    while ($pos < $textLen) {
        $openPos = strpos($maskedInline, '\\[', $pos);
        if ($openPos === false) {
            $out .= substr($maskedInline, $pos);
            break;
        }
        if (miku_cream_is_escaped($maskedInline, $openPos)) {
            $out .= substr($maskedInline, $pos, ($openPos + 2) - $pos);
            $pos = $openPos + 2;
            continue;
        }
        $search = $openPos + 2;
        $closePos = false;
        while ($search < $textLen) {
            $cand = strpos($maskedInline, '\\]', $search);
            if ($cand === false) {
                break;
            }
            if (!miku_cream_is_escaped($maskedInline, $cand)) {
                $closePos = $cand;
                break;
            }
            $search = $cand + 2;
        }
        if ($closePos === false) {
            $out .= substr($maskedInline, $pos, ($openPos + 2) - $pos);
            $pos = $openPos + 2;
            continue;
        }
        $inner = substr($maskedInline, $openPos + 2, $closePos - ($openPos + 2));
        if (trim($inner) === '') {
            $out .= substr($maskedInline, $pos, ($closePos + 2) - $pos);
            $pos = $closePos + 2;
            continue;
        }
        $out .= substr($maskedInline, $pos, $openPos - $pos);
        $safeInner = htmlspecialchars($inner, ENT_NOQUOTES, 'UTF-8');
        $beforeChunk = substr($maskedInline, 0, $openPos);
        $afterChunk = substr($maskedInline, $closePos + 2);
        $atLineStart = ($openPos === 0 || preg_match('/\n[ \t]*$/', $beforeChunk) === 1);
        $atLineEnd = ($afterChunk === '' || preg_match('/^[ \t]*\n/', $afterChunk) === 1);
        if ($atLineStart && $atLineEnd) {
            $idx = count($rawHtmlBlocks);
            $rawHtmlBlocks[$idx] = '<p class="miku-math-display">\\[' . $safeInner . '\\]</p>';
            $out .= "\n\n" . $tok . 'HTML' . $idx . "END\n\n";
        } else {
            $idx = count($inlineRestores);
            $inlineRestores[$idx] = '\\[' . $safeInner . '\\]';
            $out .= $tok . 'INLINE' . $idx . 'END';
        }
        $pos = $closePos + 2;
    }

    // 5. 保护 LaTeX 行内公式 \(...\)（不跨空行）。
    $maskedMath = $out;
    $out = '';
    $pos = 0;
    $textLen = strlen($maskedMath);
    while ($pos < $textLen) {
        $openPos = strpos($maskedMath, '\\(', $pos);
        if ($openPos === false) {
            $out .= substr($maskedMath, $pos);
            break;
        }
        if (miku_cream_is_escaped($maskedMath, $openPos)) {
            $out .= substr($maskedMath, $pos, ($openPos + 2) - $pos);
            $pos = $openPos + 2;
            continue;
        }
        $search = $openPos + 2;
        $closePos = false;
        while ($search < $textLen) {
            $cand = strpos($maskedMath, '\\)', $search);
            if ($cand === false) {
                break;
            }
            if (!miku_cream_is_escaped($maskedMath, $cand)) {
                $closePos = $cand;
                break;
            }
            $search = $cand + 2;
        }
        if ($closePos === false) {
            $out .= substr($maskedMath, $pos, ($openPos + 2) - $pos);
            $pos = $openPos + 2;
            continue;
        }
        $inner = substr($maskedMath, $openPos + 2, $closePos - ($openPos + 2));
        if (trim($inner) === '' || strpos($inner, "\n\n") !== false) {
            $out .= substr($maskedMath, $pos, ($openPos + 2) - $pos);
            $pos = $openPos + 2;
            continue;
        }
        $out .= substr($maskedMath, $pos, $openPos - $pos);
        $idx = count($inlineRestores);
        $inlineRestores[$idx] = '\\(' . htmlspecialchars($inner, ENT_NOQUOTES, 'UTF-8') . '\\)';
        $out .= $tok . 'INLINE' . $idx . 'END';
        $pos = $closePos + 2;
    }

    // 5b. 保护 $$...$$ 块级公式（防止 HyperDown 破坏下标 _、星号 *、换行 \\ 或 < >）。
    $maskedDollarDisplay = $out;
    $out = '';
    $pos = 0;
    $textLen = strlen($maskedDollarDisplay);
    while ($pos < $textLen) {
        $openPos = strpos($maskedDollarDisplay, '$$', $pos);
        if ($openPos === false) {
            $out .= substr($maskedDollarDisplay, $pos);
            break;
        }
        if (miku_cream_is_escaped($maskedDollarDisplay, $openPos)) {
            $out .= substr($maskedDollarDisplay, $pos, ($openPos + 2) - $pos);
            $pos = $openPos + 2;
            continue;
        }
        $search = $openPos + 2;
        $closePos = false;
        while ($search < $textLen) {
            $cand = strpos($maskedDollarDisplay, '$$', $search);
            if ($cand === false) {
                break;
            }
            if (!miku_cream_is_escaped($maskedDollarDisplay, $cand)) {
                $closePos = $cand;
                break;
            }
            $search = $cand + 2;
        }
        if ($closePos === false) {
            $out .= substr($maskedDollarDisplay, $pos, ($openPos + 2) - $pos);
            $pos = $openPos + 2;
            continue;
        }
        $inner = substr($maskedDollarDisplay, $openPos + 2, $closePos - ($openPos + 2));
        if (trim($inner) === '') {
            $out .= substr($maskedDollarDisplay, $pos, ($closePos + 2) - $pos);
            $pos = $closePos + 2;
            continue;
        }
        $out .= substr($maskedDollarDisplay, $pos, $openPos - $pos);
        $safeInner = htmlspecialchars($inner, ENT_NOQUOTES, 'UTF-8');
        $beforeChunk = substr($maskedDollarDisplay, 0, $openPos);
        $afterChunk = substr($maskedDollarDisplay, $closePos + 2);
        $atLineStart = ($openPos === 0 || preg_match('/\n[ \t]*$/', $beforeChunk) === 1);
        $atLineEnd = ($afterChunk === '' || preg_match('/^[ \t]*\n/', $afterChunk) === 1);
        if ($atLineStart && $atLineEnd) {
            $idx = count($rawHtmlBlocks);
            $rawHtmlBlocks[$idx] = '<p class="miku-math-display">$$' . $safeInner . '$$</p>';
            $out .= "\n\n" . $tok . 'HTML' . $idx . "END\n\n";
        } else {
            $idx = count($inlineRestores);
            $inlineRestores[$idx] = '$$' . $safeInner . '$$';
            $out .= $tok . 'INLINE' . $idx . 'END';
        }
        $pos = $closePos + 2;
    }

    // 5c. 保护 $...$ 行内公式（防止表格中的 \| / | 拆列、下标 _ 与 * 触发斜体、以及 < > 破坏 HTML）。
    $maskedDollarInline = $out;
    $out = '';
    $pos = 0;
    $textLen = strlen($maskedDollarInline);
    while ($pos < $textLen) {
        $openPos = strpos($maskedDollarInline, '$', $pos);
        if ($openPos === false) {
            $out .= substr($maskedDollarInline, $pos);
            break;
        }
        // 跳过转义 \$、$$ 或紧跟空白的 $（避免误伤货币符号）
        if (
            miku_cream_is_escaped($maskedDollarInline, $openPos) ||
            ($openPos + 1 < $textLen && $maskedDollarInline[$openPos + 1] === '$') ||
            ($openPos + 1 >= $textLen) ||
            $maskedDollarInline[$openPos + 1] === ' ' ||
            $maskedDollarInline[$openPos + 1] === "\t" ||
            $maskedDollarInline[$openPos + 1] === "\n"
        ) {
            $out .= substr($maskedDollarInline, $pos, ($openPos + 1) - $pos);
            $pos = $openPos + 1;
            continue;
        }

        // 判断当前行是否为 Markdown 表格行：表格行内的行内公式禁止跨行匹配
        $lineStartPos = strrpos(substr($maskedDollarInline, 0, $openPos), "\n");
        $linePrefix = ($lineStartPos === false)
            ? substr($maskedDollarInline, 0, $openPos)
            : substr($maskedDollarInline, $lineStartPos + 1, $openPos - $lineStartPos - 1);
        $inTableLine = preg_match('/^[ \t]*\|/', $linePrefix) === 1;

        $search = $openPos + 1;
        $closePos = false;
        while ($search < $textLen) {
            $cand = strpos($maskedDollarInline, '$', $search);
            if ($cand === false) {
                break;
            }
            $segment = substr($maskedDollarInline, $openPos + 1, $cand - ($openPos + 1));
            if (strpos($segment, "\n\n") !== false || ($inTableLine && strpos($segment, "\n") !== false)) {
                break;
            }
            $prevChar = $maskedDollarInline[$cand - 1];
            $nextChar = ($cand + 1 < $textLen) ? $maskedDollarInline[$cand + 1] : '';
            $isDouble = ($nextChar === '$');
            $isDigitAfter = ($nextChar !== '' && $nextChar >= '0' && $nextChar <= '9');
            if (
                !miku_cream_is_escaped($maskedDollarInline, $cand) &&
                !$isDouble &&
                !$isDigitAfter &&
                $prevChar !== ' ' &&
                $prevChar !== "\t" &&
                $prevChar !== "\n"
            ) {
                $closePos = $cand;
                break;
            }
            $search = $cand + ($isDouble ? 2 : 1);
        }

        if ($closePos === false) {
            $out .= substr($maskedDollarInline, $pos, ($openPos + 1) - $pos);
            $pos = $openPos + 1;
            continue;
        }

        $inner = substr($maskedDollarInline, $openPos + 1, $closePos - ($openPos + 1));
        if (trim($inner) === '') {
            $out .= substr($maskedDollarInline, $pos, ($openPos + 1) - $pos);
            $pos = $openPos + 1;
            continue;
        }

        $out .= substr($maskedDollarInline, $pos, $openPos - $pos);
        $idx = count($inlineRestores);
        $inlineRestores[$idx] = '$' . htmlspecialchars($inner, ENT_NOQUOTES, 'UTF-8') . '$';
        $out .= $tok . 'INLINE' . $idx . 'END';
        $pos = $closePos + 1;
    }

    // 6. 还原行内代码与围栏代码块，交给 Typecho Markdown 引擎正常渲染。
    $prepared = miku_cream_apply_highlights($out);
    if (!empty($inlineCodes)) {
        $prepared = (string) preg_replace_callback(
            '#' . preg_quote($tok, '#') . 'CODE(\d+)END#',
            static function ($m) use ($inlineCodes) {
                $idx = (int) $m[1];
                return isset($inlineCodes[$idx]) ? $inlineCodes[$idx] : $m[0];
            },
            $prepared
        );
    }
    if (!empty($fences)) {
        $prepared = (string) preg_replace_callback(
            '#' . preg_quote($tok, '#') . 'FENCE(\d+)END#',
            static function ($m) use ($fences) {
                $idx = (int) $m[1];
                return isset($fences[$idx]) ? $fences[$idx] : $m[0];
            },
            $prepared
        );
    }

    // 7. 执行 Markdown -> HTML 转换，再无损回填受保护的 HTML 块与公式。
    $html = (string) $convertMarkdown($prepared);

    if (!empty($rawHtmlBlocks)) {
        $html = (string) preg_replace_callback(
            '#(?:<p>\s*)?' . preg_quote($tok, '#') . 'HTML(\d+)END(?:\s*</p>)?#',
            static function ($m) use ($rawHtmlBlocks) {
                $idx = (int) $m[1];
                return isset($rawHtmlBlocks[$idx]) ? $rawHtmlBlocks[$idx] : $m[0];
            },
            $html
        );
    }
    if (!empty($inlineRestores)) {
        $html = (string) preg_replace_callback(
            '#' . preg_quote($tok, '#') . 'INLINE(\d+)END#',
            static function ($m) use ($inlineRestores) {
                $idx = (int) $m[1];
                return isset($inlineRestores[$idx]) ? $inlineRestores[$idx] : $m[0];
            },
            $html
        );
    }

    return $html;
}

/**
 * 将文章正文中的交互式 HTML 网页小组件（支持相邻的 <style> + HTML + <script> 组合）
 * 封装为与 MDmeow 一致的受限沙盒 iframe 直接渲染，隔离样式与脚本并避免 KaTeX 误扫描。
 */
function miku_cream_render_widgets($html)
{
    $html = (string) $html;
    if (
        $html === '' ||
        !class_exists('DOMDocument') ||
        !preg_match('/<\s*(?:script|style|input|button|select|textarea|output|canvas|meter|progress|form|fieldset|svg)\b|\bstyle\s*=/i', $html)
    ) {
        return $html;
    }

    // 先把 <script>/<style> 原文抽离为占位节点，避免 libxml2 HTML4 解析器改写 JS/CSS 中的特殊符号。
    $rawBlocks = [];
    $masked = preg_replace_callback(
        '#<(script|style)\b[^>]*>[\s\S]*?</\1\s*>#i',
        static function ($match) use (&$rawBlocks) {
            $idx = count($rawBlocks);
            $kind = strtolower($match[1]);
            $rawBlocks[$idx] = $match[0];
            return '<span data-miku-raw="' . $kind . '" data-miku-idx="' . $idx . '"></span>';
        },
        $html
    );

    if (!is_string($masked)) {
        return $html;
    }

    $restoreRaw = static function ($fragment) use ($rawBlocks) {
        return (string) preg_replace_callback(
            '#<span\b[^>]*data-miku-raw="(?:script|style)"[^>]*data-miku-idx="(\d+)"[^>]*>\s*</span>#i',
            static function ($m) use ($rawBlocks) {
                $idx = (int) $m[1];
                return isset($rawBlocks[$idx]) ? $rawBlocks[$idx] : $m[0];
            },
            (string) $fragment
        );
    };

    $prevErrors = libxml_use_internal_errors(true);
    $dom = new \DOMDocument('1.0', 'UTF-8');
    $loaded = $dom->loadHTML(
        '<?xml encoding="utf-8" ?><div id="__miku_widget_wrap__">' . $masked . '</div>',
        LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
    );
    libxml_clear_errors();
    libxml_use_internal_errors($prevErrors);

    if (!$loaded) {
        return $html;
    }

    $wrap = null;
    foreach ($dom->childNodes as $rootChild) {
        if ($rootChild instanceof \DOMElement && $rootChild->getAttribute('id') === '__miku_widget_wrap__') {
            $wrap = $rootChild;
            break;
        }
    }
    if (!$wrap) {
        return $html;
    }

    $isPlaceholder = static function (\DOMNode $node, $kind = null) {
        if (!($node instanceof \DOMElement) || strtolower($node->tagName) !== 'span') {
            return false;
        }
        $rawKind = strtolower($node->getAttribute('data-miku-raw'));
        if ($rawKind !== 'script' && $rawKind !== 'style') {
            return false;
        }
        return $kind === null || $rawKind === $kind;
    };

    $isOnlyPlaceholderKind = static function (\DOMElement $el, $kind) use ($isPlaceholder) {
        if ($isPlaceholder($el, $kind)) {
            return true;
        }
        if (strtolower($el->tagName) !== 'p') {
            return false;
        }
        $found = 0;
        foreach ($el->childNodes as $child) {
            if ($child->nodeType === XML_COMMENT_NODE) {
                continue;
            }
            if ($child->nodeType === XML_TEXT_NODE && trim($child->textContent) === '') {
                continue;
            }
            if ($isPlaceholder($child, $kind)) {
                $found++;
                continue;
            }
            return false;
        }
        return $found > 0;
    };

    $inspectElement = static function (\DOMElement $el) use ($isPlaceholder) {
        $hasScript = false;
        $hasStyle = false;
        $hasInteractive = false;
        $hasSvg = false;
        $hasInlineStyleAttr = false;
        $hasNestedVisualBlock = false;
        $hasRelativeImg = false;
        $hasHtmlMarkupChild = false;
        $interactiveTags = [
            'input' => true,
            'button' => true,
            'select' => true,
            'textarea' => true,
            'output' => true,
            'canvas' => true,
            'meter' => true,
            'progress' => true,
            'form' => true,
            'fieldset' => true,
        ];
        $nestedVisualTags = [
            'div' => true,
            'section' => true,
            'article' => true,
            'table' => true,
            'figure' => true,
            'header' => true,
            'footer' => true,
            'aside' => true,
            'nav' => true,
            'ul' => true,
            'ol' => true,
            'svg' => true,
        ];
        $nonCardRootTags = [
            'details' => true,
            'a' => true,
            'kbd' => true,
            'img' => true,
            'p' => true,
            'center' => true,
            'span' => true,
        ];

        $rootTag = strtolower($el->tagName);
        $rootStyle = $el->getAttribute('style');
        $stack = [$el];
        while (!empty($stack)) {
            /** @var \DOMElement $curr */
            $curr = array_pop($stack);
            $tag = strtolower($curr->tagName);
            if ($tag === 'svg') {
                $hasSvg = true;
            }
            if ($curr !== $el && isset($nestedVisualTags[$tag])) {
                $hasNestedVisualBlock = true;
            }
            if ($tag === 'img') {
                $src = trim($curr->getAttribute('src'));
                if ($src !== '' && !preg_match('/^(?:data|blob):/i', $src)) {
                    $hasRelativeImg = true;
                }
            }
            if ($isPlaceholder($curr, 'script')) {
                $hasScript = true;
            } elseif ($isPlaceholder($curr, 'style')) {
                $hasStyle = true;
            } elseif (isset($interactiveTags[$tag])) {
                // 跳过标准 Markdown 任务列表的复选框。
                $isTaskCheckbox = $tag === 'input'
                    && strtolower($curr->getAttribute('type')) === 'checkbox'
                    && $curr->parentNode instanceof \DOMElement
                    && strpos(' ' . $curr->parentNode->getAttribute('class') . ' ', ' task-list-item ') !== false;
                if (!$isTaskCheckbox) {
                    $hasInteractive = true;
                }
            }

            if ($curr->hasAttributes()) {
                foreach ($curr->attributes as $attr) {
                    $attrName = strtolower($attr->name);
                    if ($curr !== $el && ($attrName === 'class' || $attrName === 'id' || $attrName === 'style')) {
                        $hasHtmlMarkupChild = true;
                    }
                    if ($attrName === 'style' && trim($attr->value) !== '') {
                        $hasInlineStyleAttr = true;
                    }
                    if (!$hasScript && preg_match('/^on[a-z]+$/i', $attr->name)) {
                        $hasScript = true;
                    }
                }
            }

            foreach ($curr->childNodes as $child) {
                if ($child instanceof \DOMElement) {
                    $stack[] = $child;
                }
            }
        }

        $hasRichVisual = false;
        if (!$hasRelativeImg && !isset($nonCardRootTags[$rootTag])) {
            if ($hasSvg) {
                $hasRichVisual = true;
            } elseif ($hasInlineStyleAttr) {
                if (
                    $hasNestedVisualBlock ||
                    preg_match('/(?:display\s*:\s*(?:flex|grid)|border|background|padding|box-shadow|border-radius)/i', $rootStyle)
                ) {
                    $hasRichVisual = true;
                }
            }
        }

        return [
            'script' => $hasScript,
            'style' => $hasStyle,
            'interactive' => $hasInteractive,
            'richVisual' => $hasRichVisual,
            'hasHtmlMarkupChild' => $hasHtmlMarkupChild,
        ];
    };

    $children = [];
    foreach ($wrap->childNodes as $child) {
        $children[] = $child;
    }

    $classified = [];
    $skipTags = [
        'h1' => true, 'h2' => true, 'h3' => true, 'h4' => true, 'h5' => true, 'h6' => true,
        'hr' => true, 'pre' => true, 'blockquote' => true, 'details' => true,
    ];

    foreach ($children as $idx => $node) {
        if ($node->nodeType === XML_COMMENT_NODE || ($node->nodeType === XML_TEXT_NODE && trim($node->textContent) === '')) {
            $classified[$idx] = ['kind' => 'ws', 'node' => $node];
            continue;
        }
        if (!($node instanceof \DOMElement)) {
            $classified[$idx] = ['kind' => 'none', 'node' => $node];
            continue;
        }
        if ($isOnlyPlaceholderKind($node, 'script')) {
            $classified[$idx] = ['kind' => 'script', 'node' => $node];
            continue;
        }
        if ($isOnlyPlaceholderKind($node, 'style')) {
            $classified[$idx] = ['kind' => 'style', 'node' => $node];
            continue;
        }

        $tag = strtolower($node->tagName);
        if (isset($skipTags[$tag])) {
            $classified[$idx] = ['kind' => 'none', 'node' => $node];
            continue;
        }

        $traits = $inspectElement($node);
        if (($tag === 'p' || $tag === 'ul' || $tag === 'ol') && !$traits['script'] && !$traits['style'] && !$traits['interactive']) {
            $classified[$idx] = [
                'kind' => ($tag === 'p' && !empty($traits['hasHtmlMarkupChild'])) ? 'p_html' : 'none',
                'node' => $node,
                'script' => false,
                'style' => false,
                'interactive' => false,
                'richVisual' => false,
            ];
            continue;
        }

        $classified[$idx] = [
            'kind' => 'fragment',
            'node' => $node,
            'script' => $traits['script'],
            'style' => $traits['style'],
            'interactive' => $traits['interactive'],
            'richVisual' => $traits['richVisual'],
        ];
    }

    $extractRawFromNode = static function (\DOMElement $el) use ($dom, $restoreRaw, $isPlaceholder) {
        if ($isPlaceholder($el)) {
            return $restoreRaw($dom->saveHTML($el));
        }
        $out = '';
        foreach ($el->childNodes as $child) {
            $out .= $dom->saveHTML($child);
        }
        return $restoreRaw($out);
    };

    $total = count($classified);
    $groups = [];
    $i = 0;

    while ($i < $total) {
        if (
            $classified[$i]['kind'] === 'ws' ||
            $classified[$i]['kind'] === 'none' ||
            $classified[$i]['kind'] === 'p_html' ||
            $classified[$i]['kind'] === 'script'
        ) {
            $i++;
            continue;
        }

        $start = $i;
        $leadingStyles = [];
        $cursor = $i;
        while ($cursor < $total && ($classified[$cursor]['kind'] === 'style' || $classified[$cursor]['kind'] === 'ws')) {
            if ($classified[$cursor]['kind'] === 'style') {
                $leadingStyles[] = $cursor;
            }
            $cursor++;
        }

        $isPairableFragment = $cursor < $total && (
            $classified[$cursor]['kind'] === 'fragment' ||
            (!empty($leadingStyles) && $classified[$cursor]['kind'] === 'p_html')
        );
        if (!$isPairableFragment) {
            $i = max($start + 1, $cursor);
            continue;
        }

        $fragIdx = $cursor;
        $frag = $classified[$fragIdx];
        $cursor++;

        $trailingStyles = [];
        $trailingScripts = [];
        $lastMember = $fragIdx;
        while ($cursor < $total && in_array($classified[$cursor]['kind'], ['style', 'script', 'ws'], true)) {
            if ($classified[$cursor]['kind'] === 'style') {
                // 如果紧随其后的 <style> 后面跟着另一个 HTML 片段，则留给下一个小组件作为前置样式。
                $look = $cursor;
                while ($look < $total && ($classified[$look]['kind'] === 'style' || $classified[$look]['kind'] === 'ws')) {
                    $look++;
                }
                if ($look < $total && ($classified[$look]['kind'] === 'fragment' || $classified[$look]['kind'] === 'p_html')) {
                    break;
                }
                $trailingStyles[] = $cursor;
                $lastMember = $cursor;
            } elseif ($classified[$cursor]['kind'] === 'script') {
                $trailingScripts[] = $cursor;
                $lastMember = $cursor;
            }
            $cursor++;
        }

        $hasScript = !empty($frag['script']) || !empty($trailingScripts);
        $hasStyle = !empty($leadingStyles) || !empty($trailingStyles) || !empty($frag['style']);
        $hasInteractive = !empty($frag['interactive']);
        $hasRichVisual = !empty($frag['richVisual']);

        if ($hasScript || $hasStyle || $hasInteractive || $hasRichVisual) {
            $firstMember = !empty($leadingStyles) ? $leadingStyles[0] : $fragIdx;
            $groups[] = [
                'first' => $firstMember,
                'last' => $lastMember,
                'leadingStyles' => $leadingStyles,
                'frag' => $fragIdx,
                'trailingStyles' => $trailingStyles,
                'trailingScripts' => $trailingScripts,
                'hasScript' => $hasScript,
            ];
        }

        $i = $lastMember + 1;
    }

    if (empty($groups)) {
        return $html;
    }

    static $widgetSeq = 0;
    $renderedSlots = [];

    // 逆序替换 DOM 为占位槽，序列化后再注入经 htmlspecialchars 严格转义的 iframe 标记。
    for ($g = count($groups) - 1; $g >= 0; $g--) {
        $group = $groups[$g];
        $styles = [];
        foreach (array_merge($group['leadingStyles'], $group['trailingStyles']) as $idx) {
            $styles[] = $extractRawFromNode($classified[$idx]['node']);
        }
        $scripts = [];
        foreach ($group['trailingScripts'] as $idx) {
            $scripts[] = $extractRawFromNode($classified[$idx]['node']);
        }
        $fragmentHtml = $restoreRaw($dom->saveHTML($classified[$group['frag']]['node']));

        $widgetSeq++;
        $frameId = 'miku-w-' . $widgetSeq;
        $srcdoc = miku_cream_build_widget_srcdoc($styles, $fragmentHtml, $scripts, $frameId, !empty($group['hasScript']));
        $slotIdx = count($renderedSlots);
        $renderedSlots[$slotIdx] = '<div class="miku-widget-shell no-math">'
            . '<iframe class="miku-widget-frame"'
            . ' sandbox="allow-scripts"'
            . ' referrerpolicy="no-referrer"'
            . ' loading="lazy"'
            . ' title="交互式网页小组件"'
            . ' data-miku-widget-id="' . htmlspecialchars($frameId, ENT_QUOTES, 'UTF-8') . '"'
            . ' srcdoc="' . htmlspecialchars($srcdoc, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">'
            . '</iframe></div>';

        $slot = $dom->createElement('div');
        $slot->setAttribute('data-miku-widget-slot', (string) $slotIdx);

        $firstNode = $classified[$group['first']]['node'];
        $wrap->insertBefore($slot, $firstNode);

        for ($idx = $group['first']; $idx <= $group['last']; $idx++) {
            $nodeToRemove = $classified[$idx]['node'];
            if ($nodeToRemove->parentNode === $wrap) {
                $wrap->removeChild($nodeToRemove);
            }
        }
    }

    $output = '';
    foreach ($wrap->childNodes as $child) {
        $output .= $dom->saveHTML($child);
    }

    $output = $restoreRaw($output);
    return (string) preg_replace_callback(
        '#<div\b[^>]*data-miku-widget-slot="(\d+)"[^>]*>\s*</div>#i',
        static function ($m) use ($renderedSlots) {
            $slotIdx = (int) $m[1];
            return isset($renderedSlots[$slotIdx]) ? $renderedSlots[$slotIdx] : $m[0];
        },
        $output
    );
}

/**
 * 构造沙盒小组件 iframe 的 srcdoc 文档（与 MDmeow 保持一致的样式基准、CSP 与自动高度同步）。
 */
function miku_cream_build_widget_srcdoc(array $styles, $fragmentHtml, array $scripts, $frameId, $hasScript = true)
{
    $nonce = '';
    if (!$hasScript) {
        $nonce = function_exists('random_bytes') ? bin2hex(random_bytes(16)) : md5(uniqid((string) $frameId, true));
        $csp = "default-src 'none'; script-src 'nonce-" . $nonce . "'; script-src-attr 'none'; style-src 'unsafe-inline'; img-src data: blob:; font-src data:;";
        $scriptBlock = '';
        $reporterOpen = '<script nonce="' . $nonce . '">';
    } else {
        $csp = "default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; img-src data: blob:; font-src data:;";
        $scriptBlock = implode("\n", $scripts);
        $reporterOpen = '<script>';
    }
    $safeId = json_encode((string) $frameId, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    $styleBlock = implode("\n", $styles);

    return implode("\n", [
        '<!doctype html>',
        '<html lang="zh-CN">',
        '<head>',
        '<meta charset="utf-8">',
        '<meta name="viewport" content="width=device-width, initial-scale=1">',
        '<meta http-equiv="Content-Security-Policy" content="' . $csp . '">',
        '<style>',
        '*, *::before, *::after { box-sizing: border-box; }',
        'html, body { margin: 0; padding: 0; height: auto; background: transparent; overflow-x: auto; overflow-y: hidden; }',
        'body { font-family: "Sofia Sans", -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Microsoft YaHei", sans-serif; line-height: 1.5; color: #213b3a; }',
        ':where(table) { width: 100%; border-collapse: collapse; font-size: 14px; }',
        ':where(th, td) { padding: 8px 12px; border: 1px solid #dce6e5; text-align: left; }',
        ':where(th) { background: #f3f6f5; font-weight: 600; }',
        '#__miku_widget_root__ { display: flow-root; padding: 2px; }',
        '</style>',
        $styleBlock,
        '</head>',
        '<body>',
        '<div id="__miku_widget_root__">',
        $fragmentHtml,
        '</div>',
        $scriptBlock,
        $reporterOpen,
        '(function () {',
        '  var id = ' . $safeId . ';',
        "  var root = document.getElementById('__miku_widget_root__');",
        '  var last = -1;',
        '  function measure() {',
        '    if (!root) return 0;',
        '    var rect = root.getBoundingClientRect();',
        '    return Math.ceil(Math.max(rect.height, root.scrollHeight));',
        '  }',
        '  function post() {',
        '    var h = measure();',
        '    if (h > 0 && h !== last) {',
        '      last = h;',
        "      try { parent.postMessage({ type: 'miku-widget-height', id: id, height: h }, '*'); } catch (e) {}",
        '    }',
        '  }',
        "  if (typeof ResizeObserver === 'function' && root) {",
        '    new ResizeObserver(post).observe(root);',
        '  }',
        "  if (typeof MutationObserver === 'function' && root) {",
        '    new MutationObserver(post).observe(root, { childList: true, subtree: true, attributes: true, characterData: true });',
        '  }',
        "  window.addEventListener('load', post);",
        "  window.addEventListener('resize', post);",
        '  post();',
        '  setTimeout(post, 40);',
        '  setTimeout(post, 220);',
        '})();',
        '</script>',
        '</body>',
        '</html>',
    ]);
}

