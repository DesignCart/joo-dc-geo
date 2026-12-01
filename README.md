<h1>Design Cart Geo for Joomla</h1>
<p><a href="https://www.designcart.pl/laboratorium/395-geo-w-joomla-jak-dodac-szybka-odpowiedz-do-artykulu.html">Design Cart Geo adds a <strong>Quick answer</strong></a> section to Joomla articles. An editor can write the answer by hand, draft it with DeepSeek or OpenAI, or let the plugin fill in missing answers when readers visit older articles.</p>
<p>I built this plugin for tutorials where a reader may need just one detail, such as which setting to enable or whether a feature requires an API key. The short answer gives them that detail up front. The full article still has room for screenshots, examples, and exceptions.</p>
<p>Each answer is stored with its article and rendered as HTML with a heading and paragraphs. Readers and crawlers receive the same text. Once an answer has been saved, displaying it requires no API call.</p>
<h2>Quick start</h2>
<ol start="1">
<li>Install <code dir="ltr">plg_content_dc_geo.zip</code> using the Joomla extension installer.</li>
<li>Open the plugins list, find <strong>Content - Design Cart Geo</strong>, and enable it.</li>
<li>Edit a standard Joomla article and open the <strong>Design Cart Geo</strong> tab.</li>
<li>Type a few sentences into <strong>Quick answer</strong> and save the article.</li>
<li>Open the full article on your site. The answer appears above the article text by default.</li>
</ol>
<p>Manual answers work without an API key. Leave <strong>Auto</strong> off if you want to decide which articles receive an answer. An empty field then leaves the article without a quick-answer block.</p>
<h2>Choose an editorial workflow</h2>
<div>
<div>
<div>
<table>
<thead>
<tr>
<th>Workflow</th>
<th>How it works</th>
<th>When readers see the answer</th>
</tr>
</thead>
<tbody>
<tr>
<td>Write it yourself</td>
<td>Enter your answer in the article editor. Use a blank line to start a new paragraph.</td>
<td>After you save the published article.</td>
</tr>
<tr>
<td>Generate a draft</td>
<td>Click <strong>Generate with AI</strong>. The plugin uses the current article text, including unsaved edits. Review the result in the field and change any wording you want to keep precise.</td>
<td>After you save the published article.</td>
</tr>
<tr>
<td>Fill in missing answers automatically</td>
<td>Enable <strong>Auto</strong>. An eligible visit to a published article with an empty answer triggers generation and storage.</td>
<td>As soon as generation succeeds, without an editorial review step.</td>
</tr>
</tbody>
</table>
</div>
</div>
</div>
<p><strong>Regenerate with AI</strong> replaces the text currently in the field with a fresh draft. Editing the article body later does not refresh its saved answer. When an instruction, version number, or conclusion changes, revisit the answer as part of the same edit.</p>
<h2>Connect DeepSeek or OpenAI</h2>
<p>Open <strong>API connection</strong> in the plugin settings. Select your provider, enter its API key, and leave <strong>Model</strong> empty to use the corresponding default.</p>
<div>
<div>
<div>
<table>
<thead>
<tr>
<th>Provider</th>
<th>Default model</th>
</tr>
</thead>
<tbody>
<tr>
<td>DeepSeek</td>
<td><code dir="ltr">deepseek-flash</code></td>
</tr>
<tr>
<td>GPT (OpenAI)</td>
<td><code dir="ltr">gpt-4o-mini</code></td>
</tr>
</tbody>
</table>
</div>
</div>
</div>
<p>Click <strong>Test connection</strong> to send a small live request using the values currently in the form. The report shows the requested and returned model, HTTP status, response time, and token usage when available. After a successful test, click <strong>Save</strong> to apply the configuration. When editing the settings later, leaving the key field empty preserves the stored key.</p>
<p>The Joomla server makes the API request. For generation, the selected provider receives the instructions, article title, and up to <strong>20,000 characters of cleaned article text</strong>. The plugin strips HTML tags, scripts, and styles before sending the text. If an important conclusion occurs beyond that limit or appears only in a screenshot, add it when reviewing the draft.</p>
<p>For help setting up a DeepSeek account and key, see the <a href="https://www.designcart.pl/kursy/ogolne/329-jak-wygenerowac-api-key-w-deepseek-kompletny-poradnik-krok-po-kroku.html">step-by-step DeepSeek API key guide (in Polish)</a>.</p>
<h2>Configure the answer</h2>
<div>
<div>
<div>
<table>
<thead>
<tr>
<th>Setting</th>
<th>What it controls</th>
</tr>
</thead>
<tbody>
<tr>
<td><strong>Section title</strong></td>
<td>Set a heading for each content language, or leave it empty to use the built-in translation. The English default is <strong>Quick answer</strong>.</td>
</tr>
<tr>
<td><strong>Prompt</strong></td>
<td>Tell the model what information to preserve. The plugin appends the title, article text, word limit, and an instruction to answer in the article’s language.</td>
</tr>
<tr>
<td><strong>Summary length (words)</strong></td>
<td>Set a maximum of 20–500 words for generated answers. The default is 80. The plugin shortens a generated answer if it exceeds the limit.</td>
</tr>
<tr>
<td><strong>Auto</strong></td>
<td>Generate missing answers during eligible article visits. Disabled by default.</td>
</tr>
<tr>
<td><strong>Block position</strong></td>
<td>Show the answer above the article text or place it relative to an element in your template.</td>
</tr>
<tr>
<td><strong>Selector</strong></td>
<td>Identify the target element for custom placement using a simple selector such as <code dir="ltr">#article-toc-panel</code> or <code dir="ltr">nav.article-toc-bar</code>.</td>
</tr>
</tbody>
</table>
</div>
</div>
</div>
<p>For a technical tutorial, a useful prompt is: “Answer the question in the article title. Preserve the exact button or setting name. If a prerequisite changes which steps the reader should follow, include it. Use only facts stated in the article.”</p>
<h3>How Auto behaves on an existing site</h3>
<p>Enabling <strong>Auto</strong> does not start a batch job. Each published article becomes eligible when someone opens it and its answer is empty. The first request may take longer while Joomla waits for the provider. A short lock helps prevent simultaneous visits from generating the same answer twice. After an API failure, the plugin waits at least one hour before another eligible visit can trigger a retry.</p>
<p>Handwritten answers are preserved. If you clear an existing answer while Auto is enabled, a later visit can generate a replacement. For API budgeting, count generation attempts and connection tests. Repeat views of a stored answer incur no additional model usage.</p>
<h2>Position and style the block</h2>
<p>Suppose your template renders a collapsible table of contents as <code dir="ltr">&lt;nav class="article-toc-bar"&gt;</code>. To keep the answer visible when readers collapse the navigation, choose <strong>After the selector</strong> and enter <code dir="ltr">nav.article-toc-bar</code>. To place it within the collapsible area, choose <strong>Inside, at the end</strong> with the same selector.</p>
<p>The other positions are <strong>Above the article text</strong>, <strong>Before the selector</strong>, and <strong>Inside, at the start</strong>. Custom placement uses the first matching element in the rendered page. Use a simple selector for a single element. If your template changes and the target disappears, switch to <strong>Above the article text</strong> to restore standard placement.</p>
<p>The <strong>Appearance</strong> tab controls background, text and border colours, heading and body font sizes, padding, top and bottom margins, and panel width. Width accepts a percentage or a pixel value such as <code dir="ltr">720px</code> and is capped at the width of the containing element.</p>
<p>For template-specific styling, enter one or more space-separated names under <strong>Custom classes</strong>. For example, entering <code dir="ltr">tutorial-answer</code> lets your stylesheet target just these panels:</p>
<pre dir="ltr"><code data-language="css">.dc-geo.tutorial-answer {
  border-inline-start: 4px solid #347855;
}

.dc-geo.tutorial-answer .dc-geo__title {
  letter-spacing: 0.01em;
}</code></pre>
<h2>Author and license</h2>
<p>Developed by <a href="https://pawelnosko.pl">Paweł Nosko</a> at <a href="https://www.designcart.pl/">Design Cart</a>.</p>
<p>Released under the GNU General Public License, version 2 or later.</p>
