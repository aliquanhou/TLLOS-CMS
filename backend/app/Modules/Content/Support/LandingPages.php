<?php

namespace App\Modules\Content\Support;

/**
 * 行业场景页与产区页的数据与正文渲染。
 *
 * 为什么单独成类：入口门（ShopEntryController::entry）只负责分发，
 * 页面内容放这里，纯 PHP、可离线单测、不依赖 Laravel 助手。
 *
 * 写作纪律（业主定的口径，改文案前先读）：
 *   1. 数字只用我们自己台账里有的，并标明口径（C1761 登记数 ≠ 圆机厂数量）；
 *      不写行业规模、市占率、增长速度这类没有来源的数。
 *   2. 不写「唯一 / 第一 / 独家」；能力只写已实测的（手机一部出 .wac、最大 5000 针）。
 *   3. 不点企业全名做卖点（避免搭他人商誉），只写集群。
 *   4. 不承诺交期、价格、免费。
 */
final class LandingPages
{
    /** 行业场景页：slug => 数据 */
    public static function industries(): array
    {
        return [
            'knitting' => [
                'name' => '纬编针织',
                'name_en' => 'Circular Knitting',
                'title' => '纬编针织提花花型 · 大圆机 BMP 花型与 WAC 分解 | TLLOS',
                'title_en' => 'Circular Knitting Jacquard Patterns · BMP & WAC | TLLOS',
                'desc' => '针织提花花型怎么来、怎么上机：8bit BMP 意匠图、1 像素 = 1 针、按路分解成 WAC。手机浏览器即可导入 BMP 试分解，最大 5000 针。',
                'desc_en' => 'How circular-knitting jacquard patterns work: 8-bit indexed BMP, 1 px = 1 needle, decomposed per feeder into WAC. Try it in a phone browser, up to 5000 needles.',
                'lead' => '纬编针织是圆机提花的主战场：单面、双面、提花三大类都靠意匠图驱动选针。花型传错一个色号，整匹布就废——所以这一环的图纸格式比什么都重要。',
                'lead_en' => 'Circular knitting is where jacquard patterns live: single jersey, double jersey and jacquard machines are all driven by a design bitmap. One wrong colour index ruins the whole roll.',
                'sections' => [
                    ['花型从哪来', '要么从现成花型库挑，要么把客户给的图（照片、手绘、面料扫描）导进 CAD 转成索引位图。关键约束是格式：8bit 索引 BMP，1 像素 = 1 针，色号必须是离散的有限色，渐变和半透明都得先量化。'],
                    ['上机要什么', '意匠图不等于上机文件。同一张图要按机器的路数（Feeder）拆开，每路给出哪些针成圈、哪些集圈、哪些浮线，才是机器认的格式。我们导出的上机文件是单面 .wac、双面 .zip。'],
                    ['为什么在手机上做', '打样多数发生在车间和客户会议室，不在办公室。手机浏览器打开就能导入 BMP、按色号确认、分解上路、下载上机文件，省掉「回办公室再导一次」这一趟。'],
                ],
                'sections_en' => [
                    ['Where the pattern comes from', 'Either pick one from a library, or turn the customer-supplied artwork into an indexed bitmap. The hard constraint is the format: 8-bit indexed BMP, 1 px = 1 needle, discrete colours only — gradients and transparency must be quantised first.'],
                    ['What the machine needs', 'A design bitmap is not a machine file. It has to be split per feeder, telling the machine which needles knit, tuck or float on each feeder. We export single-jersey .wac and double-jersey .zip.'],
                    ['Why on a phone', 'Sampling happens on the shop floor and in customer meetings, not in the office. A phone browser can import the BMP, confirm colour indices, decompose per feeder and download the machine file.'],
                ],
                'devices' => [
                    ['常用设备', '单面圆纬机 / 双面圆纬机 / 电脑提花圆机'],
                    ['输入格式', '8bit 索引 BMP，1 像素 = 1 针'],
                    ['花宽上限', '5000 针（手机版）'],
                    ['输出', '单面 .wac / 双面 .zip'],
                    ['分解依据', '按路（Feeder），色号对应针位动作'],
                ],
                'devices_en' => [
                    ['Typical machines', 'Single jersey / double jersey / electronic jacquard circular knitters'],
                    ['Input', '8-bit indexed BMP, 1 px = 1 needle'],
                    ['Max width', '5000 needles (mobile version)'],
                    ['Output', 'Single jersey .wac / double jersey .zip'],
                    ['Decomposition', 'Per feeder; colour index maps to needle action'],
                ],
                'count_label' => '本库收录该行业企业 74 家（含产业集群统计，非全行业普查）',
                'related' => ['towel', 'lace', 'wallcovering'],
                'clusters' => ['kqiao', 'zhangcha', 'changle', 'changshu'],
            ],
            'towel' => [
                'name' => '毛巾',
                'name_en' => 'Towels',
                'title' => '毛巾提花花型 · 毛圈与提花组织设计 | TLLOS',
                'title_en' => 'Jacquard Towel Patterns · Terry & Figure Design | TLLOS',
                'desc' => '毛巾提花的花型设计要点：毛圈高度、地组织与花组织的关系、图案循环与边字。8bit BMP 意匠图，1 像素 = 1 针。',
                'desc_en' => 'Jacquard towel design: pile height, ground vs figure structure, repeat and border lettering. 8-bit BMP, 1 px = 1 needle.',
                'lead' => '毛巾的提花不是「在布上印个图」，而是靠毛圈的有无和高低织出图案。同一张意匠图，毛圈配置不同，出来的手感与立体感完全不同。',
                'lead_en' => 'Jacquard terry is not printing: the figure is woven by presence and height of pile loops. The same bitmap with different pile settings feels completely different.',
                'sections' => [
                    ['图案与组织绑定', '毛巾的每一针要么起毛圈、要么不起。设计时必须把「图案」和「组织」一起定：哪里是割绒、哪里是毛圈、哪里是地布，光有灰度图不够，要落成有限色号的索引位图。'],
                    ['循环与边字', '毛巾幅宽窄、循环多，花型要能无缝拼。边字（品牌字）通常单独占一块区域，字体要按针位对齐，写歪一个针位整条边就斜。'],
                    ['打样阶段最费时间的地方', '配色确认。同一张图在屏幕上和在毛圈布上完全是两个东西，所以要能在手机上快速换色号、看分解，不必每次回机房。'],
                ],
                'sections_en' => [
                    ['Pattern tied to structure', 'Each needle either raises a loop or not. Pattern and structure must be decided together: cut pile, loop pile, ground. A grey-scale image is not enough — it has to become an indexed bitmap with discrete colours.'],
                    ['Repeat and border lettering', 'Towels are narrow and repeat often, so the design must tile seamlessly. Brand lettering usually occupies its own band and must align to the needle grid.'],
                    ['Where sampling time goes', 'Colour approval. The same artwork on screen and on terry cloth are two different things, so fast colour swaps and decomposition on a phone save trips back to the office.'],
                ],
                'devices' => [
                    ['常用设备', '毛巾提花织机（剑杆/喷气）+ 提花装置'],
                    ['输入格式', '8bit 索引 BMP，1 像素 = 1 针'],
                    ['设计要点', '毛圈/割绒/地布分区，循环可拼'],
                    ['输出', '按机型要求导出；手机版出 .wac'],
                ],
                'devices_en' => [
                    ['Typical machines', 'Terry jacquard looms (rapier / air-jet) with jacquard device'],
                    ['Input', '8-bit indexed BMP, 1 px = 1 needle'],
                    ['Design notes', 'Pile / cut pile / ground zoning; tileable repeat'],
                    ['Output', 'Per machine requirement; .wac from the mobile version'],
                ],
                'count_label' => '本库收录毛巾及毛巾印花企业 77 家（含产业集群统计）',
                'related' => ['knitting', 'towelprint', 'lace'],
                'clusters' => ['gaoyang', 'zhoucun'],
            ],
            'lace' => [
                'name' => '绣花与花边',
                'name_en' => 'Embroidery & Lace',
                'title' => '绣花花边花型设计 · 蕾丝图案与循环 | TLLOS',
                'title_en' => 'Embroidery & Lace Pattern Design | TLLOS',
                'desc' => '花边、蕾丝、绣花的图案设计：循环宽度、接回头、镂空与密实的过渡。8bit BMP 意匠图可直接导入 CAD。',
                'desc_en' => 'Lace and embroidery design: repeat width, pattern matching, transition between openwork and dense areas.',
                'lead' => '花边和绣花的花型，难点不在画得好看，而在「接得上」：左右接回头、上下循环、镂空与密实的过渡，任何一处对不上，成品就是断的。',
                'lead_en' => 'The hard part of lace design is not looks but continuity: side-to-side repeat, vertical cycle, and the transition between openwork and dense areas.',
                'sections' => [
                    ['循环是硬约束', '花边按幅宽连续生产，图案必须能左右无缝相接。设计时先定循环宽度，再往里填内容；反过来先画图再裁循环，几乎一定接不上。'],
                    ['镂空靠组织不靠留白', '蕾丝的透明感来自组织空缺，不是把颜色画成白色。意匠图里要用明确的色号区分「有纱」与「无纱」，导出时才不会被误读。'],
                    ['打样改图要快', '客户改花边，通常只改一小段。能在手机上直接改位图、立刻分解看效果，比重新开电脑走一遍流程快得多。'],
                ],
                'sections_en' => [
                    ['Repeat is the hard constraint', 'Lace runs continuously across the width, so the pattern must match side to side. Fix the repeat width first, then fill it in.'],
                    ['Openwork is structure, not white space', 'Transparency comes from missing structure, not from painting white. The bitmap must distinguish "yarn" from "no yarn" with explicit colour indices.'],
                    ['Fast revisions', 'Customers usually change one small section. Editing the bitmap and decomposing on a phone is far faster than reopening the whole desktop flow.'],
                ],
                'devices' => [
                    ['常用设备', '经编花边机 / 电脑绣花机 / 蕾丝机'],
                    ['输入格式', '8bit 索引 BMP，1 像素 = 1 针'],
                    ['设计要点', '循环宽度先行，左右可接'],
                    ['输出', '按机型导出；手机版出 .wac'],
                ],
                'devices_en' => [
                    ['Typical machines', 'Warp-knit lace machine / computerised embroidery machine'],
                    ['Input', '8-bit indexed BMP, 1 px = 1 needle'],
                    ['Design notes', 'Repeat width first; side-to-side matching'],
                    ['Output', 'Per machine; .wac from the mobile version'],
                ],
                'count_label' => '本库收录绣花/花边企业 24 家（含产业集群统计）',
                'related' => ['knitting', 'towel', 'wallcovering'],
                'clusters' => ['changle', 'xiaoshan', 'chaonan'],
            ],
            'wallcovering' => [
                'name' => '墙布',
                'name_en' => 'Wallcovering',
                'title' => '墙布提花花型设计 · 无缝墙布图案与循环 | TLLOS',
                'title_en' => 'Jacquard Wallcovering Pattern Design | TLLOS',
                'desc' => '提花墙布与无缝墙布的图案设计：大循环、对花、色彩层次。8bit BMP 意匠图 1 像素 = 1 针。',
                'desc_en' => 'Jacquard and seamless wallcovering design: large repeats, pattern matching, colour layering.',
                'lead' => '墙布的花型尺度比服装大一个量级：一面墙是一个循环，图案要在几米范围内保持结构稳定，还要做到上下左右对花。',
                'lead_en' => 'Wallcovering repeats are an order of magnitude larger than apparel: one wall can be one repeat, and the pattern must stay structurally stable over metres while matching on all sides.',
                'sections' => [
                    ['大循环的代价', '循环越大，意匠图越大，机器一次读入的位图也越大。设计阶段就要控制色数与循环，否则上机时文件读不进或边缘错位。'],
                    ['对花是验收标准', '墙布施工按幅拼接，只要相邻两幅对不上花，整面墙就是次品。所以循环必须严格可拼，不能靠施工时凑。'],
                    ['色层次比图案更影响成交', '墙布看的是整体气质，同一图案换一套配色就是另一款产品。快速出多套配色方案，是设计端最实际的需求。'],
                ],
                'sections_en' => [
                    ['The cost of large repeats', 'Bigger repeats mean bigger bitmaps and bigger files for the machine to read. Colour count and repeat size must be controlled at design time.'],
                    ['Pattern matching is the acceptance test', 'Wallcovering is installed panel by panel; if adjacent panels do not match, the wall fails. The repeat must tile exactly.'],
                    ['Colour layering sells more than line work', 'The same motif in another palette is a different product. Producing several palettes quickly is the real design need.'],
                ],
                'devices' => [
                    ['常用设备', '大提花织机 / 提花墙布织机'],
                    ['输入格式', '8bit 索引 BMP，1 像素 = 1 针'],
                    ['设计要点', '大循环、严格对花、控制色数'],
                    ['输出', '按机型导出；手机版出 .wac'],
                ],
                'devices_en' => [
                    ['Typical machines', 'Large-repeat jacquard loom'],
                    ['Input', '8-bit indexed BMP, 1 px = 1 needle'],
                    ['Design notes', 'Large repeat, strict matching, limited colours'],
                    ['Output', 'Per machine; .wac from the mobile version'],
                ],
                'count_label' => '本库收录墙布企业 21 家（含产业集群统计）',
                'related' => ['lace', 'knitting', 'digitalprint'],
                'clusters' => ['xucun', 'kqiao'],
            ],
            'carpet' => [
                'name' => '地毯',
                'name_en' => 'Carpet',
                'title' => '地毯提花花型设计 · 阿克明斯特与威尔顿图案 | TLLOS',
                'title_en' => 'Carpet Pattern Design · Axminster & Wilton | TLLOS',
                'desc' => '阿克明斯特、威尔顿、簇绒地毯的图案设计：纱线配色、循环与拼块。意匠图按位图逐针表达。',
                'desc_en' => 'Axminster, Wilton and tufted carpet design: yarn colourways, repeats and carpet tiles.',
                'lead' => '地毯提花的复杂度来自纱线：一个花型要落到具体的纱线配色上，颜色数受限于纱架，不是想用多少用多少。',
                'lead_en' => 'Carpet jacquard complexity comes from yarn: every design must resolve to actual yarn colours, and the count is limited by the creel.',
                'sections' => [
                    ['配色即工艺', '地毯的每个色号对应一支纱。设计时色号一多，纱架就放不下；所以必须在设计阶段就把颜色压到可生产的范围。'],
                    ['三类工艺三种画法', '阿克明斯特是逐针簇绒植入纱线，威尔顿靠提花装置选纱，簇绒靠针排与花纹辊或电子控制。三者的意匠图表达方式不同，不能一张图通用。'],
                    ['拼块与循环', '方块地毯要求任意两块拼接都连续；满铺地毯要求幅与幅之间对花。循环设计从源头决定成品是否可用。'],
                ],
                'sections_en' => [
                    ['Colour is process', 'Each colour index maps to one yarn. Too many colours and the creel cannot hold them, so the palette must be reduced at design time.'],
                    ['Three processes, three ways to draw', 'Axminster inserts yarn per needle, Wilton selects yarn through a jacquard device, tufting uses needle bars with roller or electronic control. One bitmap does not serve all three.'],
                    ['Tiles and repeats', 'Carpet tiles must join seamlessly in any combination; broadloom must match between widths.'],
                ],
                'devices' => [
                    ['常用设备', '阿克明斯特织机 / 威尔顿织机 / 簇绒机'],
                    ['输入格式', '按位图逐针表达，色号 = 纱线'],
                    ['设计要点', '色数受纱架限制，先定配色再画图'],
                    ['输出', '按机型导出'],
                ],
                'devices_en' => [
                    ['Typical machines', 'Axminster loom / Wilton loom / tufting machine'],
                    ['Input', 'Needle-by-needle bitmap; colour index = yarn'],
                    ['Design notes', 'Colour count limited by creel; fix palette first'],
                    ['Output', 'Per machine'],
                ],
                'count_label' => '本库收录地毯企业 16 家（含产业集群统计）',
                'related' => ['wallcovering', 'knitting', 'digitalprint'],
                'clusters' => ['binzhou', 'qinghai'],
            ],
            'towelprint' => [
                'name' => '毛巾印花',
                'name_en' => 'Towel Printing',
                'title' => '毛巾印花图案设计 · 平网圆网与数码 | TLLOS',
                'title_en' => 'Towel Print Design · Screen & Digital | TLLOS',
                'desc' => '毛巾印花的花型准备：分色、循环、毛圈表面的图案适配。图案文件按位图与分色两套口径准备。',
                'desc_en' => 'Preparing artwork for towel printing: colour separation, repeat, and adapting graphics to terry surface.',
                'lead' => '印花毛巾的图案要经过分色：一张彩色图变成几块网版（或几个墨路），这个过程决定了成品能还原多少。',
                'lead_en' => 'Printed towels require colour separation: one colour image becomes several screens or ink channels, and that step decides how much of the original survives.',
                'sections' => [
                    ['分色决定成本', '每多一个颜色就多一块网版、多一道工序。设计阶段把颜色压到最少，是最直接的成本控制。'],
                    ['毛圈表面会吃掉细节', '同样的细线，印在平布上清楚，印在毛圈上会糊。设计时要按实际布面粗糙度加粗线条、放大最小单元。'],
                    ['循环与幅宽', '毛巾幅窄，图案循环要能整幅排布，并且接回头不能出现明显接缝。'],
                ],
                'sections_en' => [
                    ['Separation drives cost', 'Every extra colour means another screen and another pass. Reducing colours at design time is the most direct cost control.'],
                    ['Terry eats detail', 'Fine lines that read well on flat cloth blur on terry. Line weights and minimum features must be sized for the actual surface.'],
                    ['Repeat and width', 'Towels are narrow, so repeats must fit the full width without a visible seam.'],
                ],
                'devices' => [
                    ['常用工艺', '平网印花 / 圆网印花 / 数码印花'],
                    ['设计要点', '分色、线宽适配毛圈、循环整幅'],
                    ['关联能力', '图案转索引位图后可用于提花打样'],
                ],
                'devices_en' => [
                    ['Typical processes', 'Flat screen / rotary screen / digital printing'],
                    ['Design notes', 'Colour separation, line weight for terry, full-width repeat'],
                    ['Related', 'Artwork can be converted to an indexed bitmap for jacquard sampling'],
                ],
                'count_label' => '本库收录毛巾印花企业 9 家（含产业集群统计）',
                'related' => ['towel', 'digitalprint', 'knitting'],
                'clusters' => ['gaoyang'],
            ],
            'digitalprint' => [
                'name' => '数码印花',
                'name_en' => 'Digital Textile Printing',
                'title' => '数码印花花型准备 · 分色与循环处理 | TLLOS',
                'title_en' => 'Digital Textile Print Artwork Preparation | TLLOS',
                'desc' => '数码印花的花型文件准备：色彩管理、分色、循环接回头、最小单元控制。也说明与提花意匠图的区别。',
                'desc_en' => 'Preparing artwork for digital textile printing: colour management, separation, repeat matching, minimum feature size — and how it differs from jacquard bitmaps.',
                'lead' => '数码印花没有网版限制，看起来什么图都能印，但真正决定成品的是色彩管理和循环处理：屏幕上的颜色和布上的颜色，中间隔着一整套 ICC 与墨水曲线。',
                'lead_en' => 'Digital printing has no screen constraint, but colour management and repeat handling decide the result: the gap between screen colour and cloth colour is a whole ICC and ink-curve stack.',
                'sections' => [
                    ['色彩管理不是可选项', '不同布基、不同墨水、不同前处理，落色完全不同。花型文件必须按目标工艺做色彩转换，不能直接拿 RGB 图去印。'],
                    ['循环与接回头', '连续印花要求图案左右上下都能接。接不上的图，印出来就是一条条硬缝。'],
                    ['与提花是两套文件', '印花要的是分色后的连续调图像；提花要的是 8bit 索引位图，1 像素 = 1 针。同一张设计稿要分别准备，不能互相替代。'],
                ],
                'sections_en' => [
                    ['Colour management is not optional', 'Fabric, ink and pre-treatment all change the result. Artwork must be converted for the target process; raw RGB will not do.'],
                    ['Repeat matching', 'Continuous printing requires the pattern to match in both directions, otherwise visible seams appear.'],
                    ['Two different file types', 'Printing needs separated continuous-tone artwork; jacquard needs an 8-bit indexed bitmap where 1 px = 1 needle.'],
                ],
                'devices' => [
                    ['常用设备', '数码喷墨印花机（扫描式/单pass）'],
                    ['设计要点', '按布基与墨水做色彩转换、循环可接'],
                    ['与提花关系', '设计稿相同，输出文件不同'],
                ],
                'devices_en' => [
                    ['Typical machines', 'Digital inkjet printers (scanning or single-pass)'],
                    ['Design notes', 'Convert for substrate and ink; tileable repeat'],
                    ['Relation to jacquard', 'Same artwork, different output file'],
                ],
                'count_label' => '本库收录数码印花企业 8 家（含产业集群统计）',
                'related' => ['towelprint', 'wallcovering', 'knitting'],
                'clusters' => ['kqiao', 'keqiao-digital'],
            ],
            'design' => [
                'name' => '花型设计',
                'name_en' => 'Pattern Design',
                'title' => '针织花型设计 · 意匠图规范与交付格式 | TLLOS',
                'title_en' => 'Knit Pattern Design · Bitmap Specs and Deliverables | TLLOS',
                'desc' => '花型设计工作室与厂内版师的交付规范：8bit 索引 BMP、1 像素 = 1 针、色号与路数的关系，以及直接出 .wac 的方式。',
                'desc_en' => 'Delivery specs for design studios and in-house pattern makers: 8-bit indexed BMP, 1 px = 1 needle, colour index vs feeder, and exporting .wac directly.',
                'lead' => '花型设计这一环最容易出问题的地方不在审美，而在交付：设计稿交出去，厂里打不开、色号对不上、路数分了但针位错了，一张好图就白做了。',
                'lead_en' => 'In pattern design the failure point is rarely taste — it is delivery: the mill cannot open the file, colour indices mismatch, or the feeder split lands on the wrong needles.',
                'sections' => [
                    ['交付格式就三种情况', '要能直接上机，就得给索引位图（8bit BMP，1 像素 = 1 针）加色号表；要给人看效果，给预览图；要进机器，给按路分解后的上机文件。三者不能互相顶替。'],
                    ['色号是合同条款，不是审美选择', '同一个红在不同文件里编号不同，机器就按不同的针位跑。所以色号表要随文件一起交，并写清哪个号对应成圈、集圈、浮线。'],
                    ['工作室的痛点：客户当场要改', '设计交付常发生在客户现场。能在手机上打开位图、改一处、立刻分解看结果，比回工作室重跑一遍流程现实得多。'],
                ],
                'sections_en' => [
                    ['Three deliverables, not one', 'For the machine: an indexed bitmap (8-bit BMP, 1 px = 1 needle) plus a colour table. For review: a preview image. For production: the per-feeder machine file. None substitutes for another.'],
                    ['Colour index is contractual', 'The same red with a different index runs on different needles. Ship the colour table with the file and state which index means knit, tuck or float.'],
                    ['Clients want changes on the spot', 'Delivery often happens at the customer site. Opening the bitmap on a phone, editing one area and decomposing immediately is far more realistic than a trip back to the studio.'],
                ],
                'devices' => [
                    ['交付物', '索引位图 + 色号表 + 预览图 + 上机文件'],
                    ['位图规范', '8bit 索引 BMP，1 像素 = 1 针'],
                    ['色号约定', '成圈 / 集圈 / 浮线各自绑定固定色号'],
                    ['上机文件', '单面 .wac / 双面 .zip'],
                ],
                'devices_en' => [
                    ['Deliverables', 'Indexed bitmap + colour table + preview + machine file'],
                    ['Bitmap spec', '8-bit indexed BMP, 1 px = 1 needle'],
                    ['Colour convention', 'Fixed indices for knit / tuck / float'],
                    ['Machine file', 'Single jersey .wac / double jersey .zip'],
                ],
                'count_label' => '本库收录花型设计类企业 5 家（含产业集群统计）',
                'related' => ['knitting', 'lace', 'wallcovering'],
                'clusters' => ['kqiao', 'changle'],
            ],
        ];
    }

    /** 产区页：slug => 数据 */
    public static function provinces(): array
    {
        return [
            'zhejiang' => [
                'name' => '浙江',
                'name_en' => 'Zhejiang',
                'title' => '浙江针织提花产业带 · 柯桥/诸暨/海宁/桐乡 | TLLOS',
                'title_en' => 'Zhejiang Knitting Clusters · Keqiao, Zhuji, Haining, Tongxiang | TLLOS',
                'desc' => '浙江是全国针织最密集的省：柯桥面料、诸暨袜业、桐乡毛衫、海宁家纺。这一页给集群结构、设备口径与花型入口。',
                'desc_en' => 'Zhejiang is the densest knitting province in China: Keqiao fabric, Zhuji socks, Tongxiang sweaters, Haining home textiles.',
                'lead' => '按 C1761 口径，浙江登记 11003 家针织类企业，占全国这批统计的一半以上。但这不是「圆机厂有 11003 家」——这个数包含袜机、横机、经编、无缝等全部针织品类，真正以圆机为主体的只是其中一部分。',
                'lead_en' => 'Under the C1761 classification Zhejiang registers 11,003 knitting enterprises, over half of that national total — but that is not 11,003 circular-knitting mills; it covers socks, flat knitting, warp knitting and seamless as well.',
                'sections' => [
                    ['集群不是一个东西', '柯桥是面料集散与圆机+经编混合；诸暨主体是袜机；桐乡是羊毛衫横机；海宁许村是装饰布、马桥是经编。把「浙江=圆机大省」当结论，会做错页面也会找错客户。'],
                    ['设备决定花型格式', '圆机要的是按路分解的 WAC；横机、袜机、无缝机是另外的路子。同一份花型在不同设备上不能直接照搬。'],
                    ['这一带最缺什么', '不是缺花型，是缺「快速确认这张图能不能上我这台机」。所以工具入口比图库入口更该放在前面。'],
                ],
                'sections_en' => [
                    ['Clusters are not one thing', 'Keqiao is fabric trading plus circular and warp knitting; Zhuji is mainly socks; Tongxiang is flat-knit sweaters; Haining has upholstery fabric and warp knitting. Treating the province as one market leads to the wrong pages and the wrong customers.'],
                    ['Machines decide the file format', 'Circular knitters need a per-feeder WAC; flat knitting, socks and seamless follow other paths.'],
                    ['What this region lacks', 'Not patterns, but a fast answer to "can this artwork run on my machine".'],
                ],
                'members' => [
                    ['绍兴柯桥', 2569], ['诸暨', 2119], ['桐乡', 1635], ['海宁', 940],
                    ['义乌', 481], ['越城', 410], ['萧山', 241], ['秀洲（洪合）', 180],
                    ['浦江', 176], ['象山', 135], ['东阳', 134], ['上虞', 132],
                    ['椒江', 123], ['平湖', 112], ['金东', 104], ['新昌', 92], ['慈溪', 89],
                ],
                'count_label' => '省级 C1761 登记 11003 家；下表为县市集群登记数（同一口径，不可相加替代省级数）',
                'related_industries' => ['knitting', 'lace', 'wallcovering'],
            ],
            'jiangsu' => [
                'name' => '江苏',
                'name_en' => 'Jiangsu',
                'title' => '江苏针织提花产业带 · 常熟/江阴/张家港/吴江 | TLLOS',
                'title_en' => 'Jiangsu Knitting Clusters · Changshu, Jiangyin, Zhangjiagang, Wujiang | TLLOS',
                'desc' => '江苏以经编、纬编与家纺并重：常熟经编纬编、江阴毛纺、张家港毛纺针织、吴江经编喷织。',
                'desc_en' => 'Jiangsu mixes warp knitting, circular knitting and home textiles: Changshu, Jiangyin, Zhangjiagang, Wujiang.',
                'lead' => '江苏的路子和浙江不同：经编比重更高，家纺与毛纺叠在一起。经编花边要的是循环与组织，纬编要的是按路分解，两类需求不能混在一页里讲。',
                'lead_en' => 'Jiangsu differs from Zhejiang: more warp knitting, with home textiles and wool spinning layered in. Warp lace needs repeat and structure; circular knitting needs per-feeder decomposition.',
                'sections' => [
                    ['经编与纬编要分开讲', '常熟、吴江的经编花边，核心是循环与梳栉组织；江阴、张家港的毛纺针织更接近圆机与横机的逻辑。页面与工具入口要按设备分流。'],
                    ['家纺带的花型逻辑', '家纺看整体风格与配色套系，同一母题出多套配色比出多款母题更有效。'],
                    ['离上海近的优势', '贸易与设计资源集中，打样需求碎片化、频次高，适合手机端快速试分解。'],
                ],
                'sections_en' => [
                    ['Warp and circular are different conversations', 'Warp lace in Changshu and Wujiang turns on repeats and guide-bar structure; wool knitting in Jiangyin and Zhangjiagang follows circular and flat-knit logic.'],
                    ['Home textiles think in palettes', 'Several palettes of one motif outsell several motifs.'],
                    ['Close to Shanghai', 'Trading and design resources concentrate here, so sampling requests are fragmented and frequent.'],
                ],
                'members' => [
                    ['常熟', 362], ['江阴', 187], ['张家港', 149], ['吴江', 144], ['武进', 86], ['锡山', 77],
                ],
                'count_label' => '省级 C1761 登记 1784 家；下表为县市集群登记数（同一口径）',
                'related_industries' => ['lace', 'knitting', 'wallcovering'],
            ],
            'guangdong' => [
                'name' => '广东',
                'name_en' => 'Guangdong',
                'title' => '广东针织提花产业带 · 张槎/潮南/潮阳/峡山 | TLLOS',
                'title_en' => 'Guangdong Knitting Clusters · Zhangcha, Chaonan, Chaoyang, Xiashan | TLLOS',
                'desc' => '广东以佛山张槎圆机面料、汕头潮南潮阳内衣与花边、峡山内衣面料为主。',
                'desc_en' => 'Guangdong centers on Zhangcha circular-knit fabric in Foshan, and underwear and lace in Chaonan, Chaoyang and Xiashan.',
                'lead' => '广东是圆机最集中的南方集群之一：佛山张槎做针织面料，汕头一带做内衣、无缝与花边。两边的设备结构差别很大，一边是圆机，一边是无缝机与经编。',
                'lead_en' => 'Guangdong hosts one of the densest southern circular-knitting clusters: Zhangcha in Foshan for fabric, Shantou for underwear, seamless and lace.',
                'sections' => [
                    ['张槎是圆机主战场', '以针织面料为主，单面双面提花都做，对花型文件格式要求最接近标准圆机流程。'],
                    ['汕头一带是无缝与花边', '潮南、潮阳、峡山做内衣、无缝与花边，设备是无缝机与经编花边机，不是圆机。把圆机话术套上去会显得不懂行。'],
                    ['旺季打样压力大', '内衣与面料都有明显旺季，打样集中爆发时，「不用回办公室」这一条的价值最直接。'],
                ],
                'sections_en' => [
                    ['Zhangcha is circular knitting', 'Mainly knitted fabric, single and double jacquard, closest to the standard circular workflow.'],
                    ['Shantou is seamless and lace', 'Chaonan, Chaoyang and Xiashan run seamless machines and warp lace machines, not circular knitters.'],
                    ['Sampling peaks in season', 'Underwear and fabric both have sharp seasons, when "no trip back to the office" matters most.'],
                ],
                'members' => [
                    ['佛山禅城（张槎）', 511], ['潮南', 208], ['潮阳', 106], ['汕头峡山', '—'],
                ],
                'count_label' => '省级 C1761 登记 1778 家；下表为县市集群登记数（同一口径）',
                'related_industries' => ['knitting', 'lace', 'towel'],
            ],
            'fujian' => [
                'name' => '福建',
                'name_en' => 'Fujian',
                'title' => '福建针织提花产业带 · 长乐经编花边/晋江/英林 | TLLOS',
                'title_en' => 'Fujian Knitting Clusters · Changle, Jinjiang, Yinglin | TLLOS',
                'desc' => '福建以长乐经编花边与纬编面料、晋江鞋材与服装、英林泳装内衣面料为主，也是国产圆机整机厂最集中的省份之一。',
                'desc_en' => 'Fujian: Changle warp lace and circular fabric, Jinjiang footwear and apparel, Yinglin swimwear fabric — and one of the densest clusters of domestic circular-machine builders.',
                'lead' => '福建有个别处没有的特点：这里既是用机器的厂，也是造机器的厂。长乐做经编花边与纬编面料，晋江做鞋材服装，英林做泳装内衣面料；同时国产圆机整机厂大量集中在泉州一带。',
                'lead_en' => 'Fujian is unusual: it both uses and builds the machines. Changle runs warp lace and circular fabric, Jinjiang footwear and apparel, Yinglin swimwear — and domestic circular-machine builders concentrate around Quanzhou.',
                'sections' => [
                    ['长乐：经编花边重镇', '经编花边对循环与梳栉组织的要求最高，花型接不上就是废布。'],
                    ['晋江英林：鞋材与泳装面料', '这类面料对弹性和花型贴合度要求高，打样频次密。'],
                    ['造机器的地方对参数最敏感', '泉州一带整机厂多，讨论花型时会直接问「多少针、几路、能不能分解」——所以参数与格式必须写清楚，含糊会被一眼看穿。'],
                ],
                'sections_en' => [
                    ['Changle: warp lace heartland', 'Warp lace is unforgiving on repeat and guide-bar structure.'],
                    ['Jinjiang and Yinglin: footwear and swimwear fabric', 'High requirements on stretch and pattern fit, with dense sampling cycles.'],
                    ['A machine-building region', 'Around Quanzhou, buyers ask about needles, feeders and decomposition directly — vague claims get spotted at once.'],
                ],
                'members' => [
                    ['长乐', 583], ['晋江', 244], ['晋江英林', '—'],
                ],
                'count_label' => '省级 C1761 登记 1160 家；下表为县市集群登记数（同一口径）',
                'related_industries' => ['lace', 'knitting', 'towel'],
            ],
        ];
    }

    /** 取一页；slug 不存在返回 null（入口门据此给 404 + noindex） */
    public static function find(string $kind, string $slug): ?array
    {
        $all = $kind === 'regions' ? self::provinces() : self::industries();

        return $all[$slug] ?? null;
    }

    public static function kindLabel(string $kind, bool $en = false): string
    {
        if ($kind === 'regions') {
            return $en ? 'Industry clusters' : '产业带';
        }

        return $en ? 'Industries' : '行业场景';
    }

    public static function kindPath(string $kind): string
    {
        return '/shop/' . ($kind === 'regions' ? 'regions' : 'industries');
    }

    public static function render(array $page, string $kind, string $slug, bool $en = false): string
    {
        $name    = (string) ($en ? ($page['name_en'] ?? $page['name']) : $page['name']);
        $lead    = (string) ($en ? ($page['lead_en'] ?? $page['lead']) : $page['lead']);
        $secs    = $en ? ($page['sections_en'] ?? $page['sections']) : $page['sections'];
        $devices = $en ? ($page['devices_en'] ?? $page['devices'] ?? []) : ($page['devices'] ?? []);

        $homeUrl = $en ? '/en' : '/';
        $libUrl  = $en ? '/en/shop' : '/shop';
        $kindUrl = ($en ? '/en' : '') . self::kindPath($kind);

        $out  = '<div style="font:15px/1.7 -apple-system,system-ui,sans-serif;max-width:760px;margin:0 auto;padding:28px 20px;color:#1b1b1b">';

        $out .= '<nav aria-label="breadcrumb" style="margin:0 0 14px;font-size:13px;color:#8a8a8a">'
            . '<a href="' . self::esc($homeUrl) . '" style="color:#8a8a8a;text-decoration:none">'
            . self::esc($en ? 'Home' : '首页') . '</a><span style="margin:0 6px;opacity:.5">&rsaquo;</span>'
            . '<a href="' . self::esc($kindUrl) . '" style="color:#8a8a8a;text-decoration:none">'
            . self::esc(self::kindLabel($kind, $en)) . '</a><span style="margin:0 6px;opacity:.5">&rsaquo;</span>'
            . '<span>' . self::esc($name) . '</span></nav>';

        $out .= '<h1 style="font-size:22px;margin:0 0 10px">' . self::esc($name) . '</h1>';
        $out .= '<p style="margin:0 0 16px">' . self::esc($lead) . '</p>';

        foreach ($secs as $s) {
            $out .= '<h2 style="font-size:17px;margin:18px 0 8px">' . self::esc((string) $s[0]) . '</h2>';
            $out .= '<p style="margin:0 0 10px">' . self::esc((string) $s[1]) . '</p>';
        }

        // 设备/工艺口径表：这类参数是懂行的人第一眼看的地方
        if ($devices) {
            $out .= '<h2 style="font-size:17px;margin:18px 0 8px">'
                . self::esc($en ? 'Process reference' : '设备与口径') . '</h2>';
            $out .= '<table style="border-collapse:collapse;margin:0 0 14px;font-size:14px">';
            foreach ($devices as $d) {
                $out .= '<tr><th style="text-align:left;padding:6px 12px 6px 0;border-bottom:1px solid #ededed;'
                    . 'font-weight:600;width:110px">' . self::esc((string) $d[0]) . '</th>'
                    . '<td style="padding:6px 0;border-bottom:1px solid #ededed">' . self::esc((string) $d[1]) . '</td></tr>';
            }
            $out .= '</table>';
        }

        // 产区页：县市集群表
        if (!empty($page['members'])) {
            $out .= '<h2 style="font-size:17px;margin:18px 0 8px">'
                . self::esc($en ? 'Counties and clusters' : '县市与集群') . '</h2>';
            $out .= '<table style="border-collapse:collapse;margin:0 0 14px;font-size:14px">'
                . '<tr><th style="text-align:left;padding:6px 12px 6px 0;border-bottom:1px solid #ededed">'
                . self::esc($en ? 'Cluster' : '集群')
                . '</th><th style="text-align:right;padding:6px 0;border-bottom:1px solid #ededed">'
                . self::esc($en ? 'Registered (C1761)' : '登记数（C1761）') . '</th></tr>';
            foreach ($page['members'] as $m) {
                $out .= '<tr><td style="padding:6px 12px 6px 0;border-bottom:1px solid #f3f3f3">'
                    . self::esc((string) $m[0]) . '</td><td style="text-align:right;padding:6px 0;'
                    . 'border-bottom:1px solid #f3f3f3">' . self::esc((string) $m[1]) . '</td></tr>';
            }
            $out .= '</table>';
        }

        if (!$en && !empty($page['count_label'])) {
            $out .= '<p style="margin:0 0 16px;font-size:13px;color:#8a8a8a">'
                . self::esc((string) $page['count_label']) . '</p>';
        }

        // 内链：到图库、到工具、到相邻场景
        $out .= '<h2 style="font-size:17px;margin:18px 0 8px">'
            . self::esc($en ? 'Next step' : '下一步') . '</h2>';
        $out .= '<ul style="margin:0 0 14px;padding-left:18px;line-height:1.9">';
        $out .= '<li><a href="' . self::esc($libUrl) . '" style="color:#0b6b33">'
            . self::esc($en ? 'Browse the jacquard BMP pattern library' : '浏览针织提花 BMP 花型库') . '</a></li>';
        $out .= '<li><a href="https://bmp.tllos.com/h5.html" style="color:#0b6b33">'
            . self::esc($en
                ? 'Mobile jacquard CAD: import BMP, decompose per feeder, export .wac'
                : '手机版提花 CAD：导入 BMP、按路分解、导出 .wac 上机文件') . '</a></li>';

        $rel = [];
        if ($kind === 'regions' && !empty($page['related_industries'])) {
            foreach ($page['related_industries'] as $s) {
                $t = self::industries()[$s] ?? null;
                if ($t) {
                    $rel[] = [($en ? '/en' : '') . '/shop/industries/' . $s, $en ? ($t['name_en'] ?? $t['name']) : $t['name']];
                }
            }
        } elseif ($kind === 'industries' && !empty($page['related'])) {
            foreach ($page['related'] as $s) {
                $t = self::industries()[$s] ?? null;
                if ($t) {
                    $rel[] = [($en ? '/en' : '') . '/shop/industries/' . $s, $en ? ($t['name_en'] ?? $t['name']) : $t['name']];
                }
            }
        }
        foreach ($rel as $r) {
            $out .= '<li><a href="' . self::esc($r[0]) . '" style="color:#0b6b33">' . self::esc($r[1]) . '</a></li>';
        }
        $out .= '</ul>';

        $out .= '</div>';

        return $out;
    }

    /** 产区页要能链到产区总览与行业总览 */
    public static function indexLinks(bool $en = false): array
    {
        return [
            ['href' => ($en ? '/en' : '') . '/shop/industries', 'label' => $en ? 'All industries' : '全部行业场景'],
            ['href' => ($en ? '/en' : '') . '/shop/regions', 'label' => $en ? 'All clusters' : '全部产业带'],
        ];
    }

    /** 总览页：把 8 个行业 / 4 个产区串成一张内链网，爬虫不从任何一个页面走死胡同 */
    public static function renderIndex(string $kind, bool $en = false): string
    {
        $all = $kind === 'regions' ? self::provinces() : self::industries();
        $label = self::kindLabel($kind, $en);

        $out = '<div style="font:15px/1.7 -apple-system,system-ui,sans-serif;max-width:760px;margin:0 auto;padding:28px 20px;color:#1b1b1b">';
        $out .= '<nav aria-label="breadcrumb" style="margin:0 0 14px;font-size:13px;color:#8a8a8a">'
            . '<a href="' . self::esc($en ? '/en' : '/') . '" style="color:#8a8a8a;text-decoration:none">'
            . self::esc($en ? 'Home' : '首页') . '</a><span style="margin:0 6px;opacity:.5">&rsaquo;</span>'
            . '<span>' . self::esc($label) . '</span></nav>';

        $out .= '<h1 style="font-size:22px;margin:0 0 10px">' . self::esc($label) . '</h1>';
        $out .= '<p style="margin:0 0 16px">' . self::esc($en
            ? 'Pick the industry or cluster you work in — each page explains the process, the file format the machines expect, and how to get from an artwork to a machine file.'
            : '按你所在的行业或产区选：每页写清工艺、机器认的文件格式，以及从一张图走到上机文件的路径。') . '</p>';

        $out .= '<ul style="margin:0 0 16px;padding-left:18px;line-height:2">';
        foreach ($all as $slug => $p) {
            $name = $en ? ($p['name_en'] ?? $p['name']) : $p['name'];
            $href = ($en ? '/en' : '') . self::kindPath($kind) . '/' . $slug;
            $out .= '<li><a href="' . self::esc($href) . '" style="color:#0b6b33">' . self::esc($name) . '</a></li>';
        }
        $out .= '</ul>';

        $other = $kind === 'regions' ? 'industries' : 'regions';
        $out .= '<p style="margin:0"><a href="' . self::esc(($en ? '/en' : '') . self::kindPath($other)) . '" style="color:#0b6b33">'
            . self::esc($en
                ? ('See also: ' . self::kindLabel($other, true))
                : ('另见：' . self::kindLabel($other, false)))
            . '</a></p>';

        $out .= '</div>';

        return $out;
    }

    private static function esc(string $v): string
    {
        return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
