<?php

/**
 * 内容块注册表（Block Registry）
 *
 * 设计口径：
 *  - 块结构不以字符串序列化进正文，避免每次渲染都要解析；
 *  - 我们把块存成结构化 JSON（posts.content_blocks），读出即结构，无需解析；
 *  - 注册表是声明式的：一个块 = 元信息 + 字段 schema + teardown 声明。
 *    schema 决定后台插入器的表单、服务端校验、以及 PDF/邮件等其它端点的渲染输入。
 *
 * 字段类型（field.type）：
 *  text / textarea / richtext / number / select / media / repeater / table
 *
 * teardown：模块或块被下线时需要清理什么。此文件里的块不落独立表，故为 'none'；
 * 若将来某个块要落表，必须在此声明表名，供 `blocks:audit` 校验"卸载不留脏"。
 */

return [

    'version' => 1,

    // 块分组（后台插入器按此归类）
    'groups' => [
        'basic'    => '基础',
        'media'    => '媒体',
        'industry' => '行业',
    ],

    'blocks' => [

        'paragraph' => [
            'label' => '文本段落',
            'icon'  => '¶',
            'group' => 'basic',
            'desc'  => '一段富文本，用于正文叙述',
            'teardown' => 'none',
            'fields' => [
                ['name' => 'text', 'type' => 'richtext', 'label' => '内容', 'required' => true, 'default' => ''],
            ],
        ],

        'heading' => [
            'label' => '标题',
            'icon'  => 'H',
            'group' => 'basic',
            'desc'  => '小节标题（h2/h3）',
            'teardown' => 'none',
            'fields' => [
                ['name' => 'text', 'type' => 'text', 'label' => '标题文字', 'required' => true, 'default' => ''],
                ['name' => 'level', 'type' => 'select', 'label' => '级别', 'required' => false, 'default' => 'h2',
                 'options' => [['value' => 'h2', 'label' => '二级标题'], ['value' => 'h3', 'label' => '三级标题']]],
            ],
        ],

        'image' => [
            'label' => '单图',
            'icon'  => '◪',
            'group' => 'media',
            'desc'  => '一张图片，可带说明',
            'teardown' => 'none',
            'fields' => [
                ['name' => 'url', 'type' => 'media', 'label' => '图片', 'required' => true, 'default' => ''],
                ['name' => 'alt', 'type' => 'text', 'label' => '替代文字', 'required' => false, 'default' => ''],
                ['name' => 'caption', 'type' => 'text', 'label' => '图注', 'required' => false, 'default' => ''],
            ],
        ],

        'gallery' => [
            'label' => '图集',
            'icon'  => '▦',
            'group' => 'media',
            'desc'  => '多图网格，适合花型多配色展示',
            'teardown' => 'none',
            'fields' => [
                ['name' => 'columns', 'type' => 'select', 'label' => '每行张数', 'required' => false, 'default' => '3',
                 'options' => [['value' => '2', 'label' => '2 列'], ['value' => '3', 'label' => '3 列'], ['value' => '4', 'label' => '4 列']]],
                ['name' => 'images', 'type' => 'repeater', 'label' => '图片列表', 'required' => true, 'default' => [],
                 'item' => [
                     ['name' => 'url', 'type' => 'media', 'label' => '图片', 'required' => true, 'default' => ''],
                     ['name' => 'caption', 'type' => 'text', 'label' => '图注', 'required' => false, 'default' => ''],
                 ],
                ],
            ],
        ],

        // ===== 行业块：通用建站平台没有，针织图案站必须有 =====
        'spec_table' => [
            'label' => '图案参数表',
            'icon'  => '≡',
            'group' => 'industry',
            'desc'  => '花宽/花高/针数/颜色数等参数，前台与 PDF 报价单共用同一份数据',
            'teardown' => 'none',
            'fields' => [
                ['name' => 'title', 'type' => 'text', 'label' => '表标题', 'required' => false, 'default' => '图案参数'],
                ['name' => 'rows', 'type' => 'table', 'label' => '参数行', 'required' => true, 'default' => [],
                 'columns' => [
                     ['name' => 'label', 'label' => '参数名', 'type' => 'text', 'width' => '40%'],
                     ['name' => 'value', 'label' => '值', 'type' => 'text', 'width' => '60%'],
                 ],
                ],
            ],
        ],

        'machine_compat' => [
            'label' => '机台兼容',
            'icon'  => '⚙',
            'group' => 'industry',
            'desc'  => '可上机的机型与针数范围，避免客户买错',
            'teardown' => 'none',
            'fields' => [
                ['name' => 'title', 'type' => 'text', 'label' => '表标题', 'required' => false, 'default' => '机台兼容'],
                ['name' => 'rows', 'type' => 'table', 'label' => '机型行', 'required' => true, 'default' => [],
                 'columns' => [
                     ['name' => 'machine', 'label' => '机型', 'type' => 'text', 'width' => '34%'],
                     ['name' => 'needle', 'label' => '针数范围', 'type' => 'text', 'width' => '26%'],
                     ['name' => 'note', 'label' => '说明', 'type' => 'text', 'width' => '40%'],
                 ],
                ],
            ],
        ],

        'download_card' => [
            'label' => '下载凭证卡',
            'icon'  => '⤓',
            'group' => 'industry',
            'desc'  => '数字商品的交付说明与下载入口（仅展示文案，真实凭证走订单体系）',
            'teardown' => 'none',
            'fields' => [
                ['name' => 'title', 'type' => 'text', 'label' => '卡片标题', 'required' => true, 'default' => '购买后可下载'],
                ['name' => 'desc', 'type' => 'textarea', 'label' => '说明', 'required' => false, 'default' => ''],
                ['name' => 'cta', 'type' => 'text', 'label' => '按钮文案', 'required' => false, 'default' => '去我的图案'],
                ['name' => 'url', 'type' => 'text', 'label' => '按钮链接', 'required' => false, 'default' => '/my/patterns'],
            ],
        ],

    ],
];
